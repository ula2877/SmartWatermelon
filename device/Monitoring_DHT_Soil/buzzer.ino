#include "config.h"

extern bool pompa;
extern unsigned long waktuMulaiPompa;

// =========================================
// BUZZER SAAT STARTUP
// =========================================
void buzzerStartup() {
  for (int i = 0; i < 2; i++) {
    digitalWrite(BUZZER_PIN, HIGH);
    delay(150);
    digitalWrite(BUZZER_PIN, LOW);
    delay(150);
  }
}

// =========================================
// KONTROL BUZZER NON-BLOCKING
// =========================================
void kontrolBuzzer() {
  if (!pompa) {
    digitalWrite(BUZZER_PIN, LOW);
    return;
  }

  // Pola: Beep - Beep - Jeda - Ulangi
  unsigned long periode =
    (2 * durasiBeep) + jedaBeep + jedaSiklus;

  unsigned long waktu =
    (millis() - waktuMulaiPompa) % periode;

  if (waktu < durasiBeep) {
    digitalWrite(BUZZER_PIN, HIGH);
  } else if (waktu < durasiBeep + jedaBeep) {
    digitalWrite(BUZZER_PIN, LOW);
  } else if (waktu < (2 * durasiBeep) + jedaBeep) {
    digitalWrite(BUZZER_PIN, HIGH);
  } else {
    digitalWrite(BUZZER_PIN, LOW);
  }
}