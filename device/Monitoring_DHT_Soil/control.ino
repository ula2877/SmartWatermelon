#include "config.h"

extern int soilMoisture;
extern bool sensorSoilOK;
extern bool pompa;
extern bool emergencyStopped;
extern bool manualPumpRequest;
extern bool modeAutomatic;
extern int thresholdOn;
extern int thresholdOff;
extern unsigned long maxPumpDuration;
extern unsigned long minIrrigationInterval;
extern unsigned long waktuMulaiPompa;
extern bool hasPumpStoppedAt;
extern unsigned long lastPumpStoppedAt;
extern String pendingPumpReason;
extern bool telemetryNowRequested;

// =========================================
// TERAPKAN STATE POMPA (satu pintu untuk relay)
// =========================================
void applyPumpState(bool on, const char* reason) {
  bool statusSebelumnya = pompa;
  pompa = on;

  digitalWrite(RELAY_PIN, pompa ? HIGH : LOW);

  // Tidak ada perubahan status: jangan mengarang alasan.
  if (pompa == statusSebelumnya) return;

  pendingPumpReason = reason ? String(reason) : "";
  telemetryNowRequested = true;

  if (pompa) {
    waktuMulaiPompa = millis();
    Serial.print("POMPA MULAI MENYALA");
    if (pendingPumpReason.length() > 0) {
      Serial.print(" (");
      Serial.print(pendingPumpReason);
      Serial.print(")");
    }
    Serial.println();
  } else {
    digitalWrite(BUZZER_PIN, LOW);
    hasPumpStoppedAt = true;
    lastPumpStoppedAt = millis();
    Serial.print("POMPA BERHENTI");
    if (pendingPumpReason.length() > 0) {
      Serial.print(" (");
      Serial.print(pendingPumpReason);
      Serial.print(")");
    }
    Serial.println();
  }
}

bool pumpMaxDurationReached() {
  if (!pompa || maxPumpDuration == 0) return false;
  return (millis() - waktuMulaiPompa) >= maxPumpDuration * 1000UL;
}

// =========================================
// KONTROL POMPA
// =========================================
void kontrolPompa() {
  // Emergency stop = prioritas tertinggi dan mengunci pompa OFF.
  if (emergencyStopped) {
    applyPumpState(false, "emergency_stop");
    return;
  }

  // Sensor error = pompa wajib OFF (tidak ada alasan spesifik dalam daftar).
  if (!sensorSoilOK) {
    applyPumpState(false, nullptr);
    return;
  }

  // -------------------------------------
  // MODE MANUAL
  // -------------------------------------
  if (!modeAutomatic) {
    if (manualPumpRequest) {
      if (pumpMaxDurationReached()) {
        manualPumpRequest = false;
        Serial.println("Batas durasi maksimal pompa tercapai (manual).");
        applyPumpState(false, "max_duration");
      } else {
        applyPumpState(true, "manual_on");
      }
    } else {
      applyPumpState(false, "manual_off");
    }
    return;
  }

  // -------------------------------------
  // MODE OTOMATIS (hysteresis)
  // -------------------------------------
  manualPumpRequest = false;

  if (pumpMaxDurationReached()) {
    applyPumpState(false, "max_duration");
    Serial.println("Batas durasi maksimal pompa tercapai (otomatis).");
    return;
  }

  if (!pompa) {
    bool minIntervalOk = !hasPumpStoppedAt ||
      ((millis() - lastPumpStoppedAt) >= minIrrigationInterval * 1000UL);

    if (soilMoisture <= thresholdOn && minIntervalOk) {
      applyPumpState(true, "threshold_on");
    }
  } else if (soilMoisture >= thresholdOff) {
    applyPumpState(false, "threshold_off");
  }
}
