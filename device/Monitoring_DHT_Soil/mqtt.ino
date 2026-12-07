#include "config.h"

extern bool modeAutomatic;
extern int thresholdOn;
extern int thresholdOff;
extern unsigned long maxPumpDuration;
extern unsigned long minIrrigationInterval;
extern unsigned long offlineTimeout;
extern unsigned long sensorReadInterval;
extern unsigned long dataSendInterval;
extern int dryAdc;
extern int wetAdc;
extern unsigned int configVersion;

extern bool emergencyStopped;
extern bool manualPumpRequest;
extern bool pompa;
extern bool sensorSoilOK;
extern String pendingPumpReason;
extern bool telemetryNowRequested;
extern int adcSoil;
extern int soilMoisture;
extern float temperature;
extern float humidity;
extern String deviceUid;

extern PubSubClient mqttClient;
extern unsigned long lastMqttAttempt;

// =========================================
// WIFI
// =========================================
void ensureWifi() {
  if (WiFi.status() == WL_CONNECTED) return;

  static unsigned long lastAttempt = 0;
  if (lastAttempt != 0 && (millis() - lastAttempt) < 10000) return;
  lastAttempt = millis();

  Serial.print("Menghubungkan WiFi: ");
  Serial.println(WIFI_SSID);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
}

// =========================================
// MQTT CONNECT / RECONNECT
// =========================================
void ensureMqtt() {
  if (WiFi.status() != WL_CONNECTED) return;
  if (mqttClient.connected()) return;

  if (lastMqttAttempt != 0 && (millis() - lastMqttAttempt) < MQTT_RECONNECT_MS) return;
  lastMqttAttempt = millis();

  String clientId = String(MQTT_CLIENT_PREFIX) + deviceUid;
  Serial.print("Menghubungkan MQTT: ");
  Serial.println(clientId);

  if (!mqttClient.connect(clientId.c_str())) {
    Serial.print("MQTT gagal, state=");
    Serial.println(mqttClient.state());
    return;
  }

  Serial.println("MQTT terhubung.");

  // Retained config akan langsung dikirim broker setelah subscribe.
  mqttClient.subscribe(TOPIC_CONFIG, MQTT_QOS);
  mqttClient.subscribe(TOPIC_PUMP_ON, MQTT_QOS);
  mqttClient.subscribe(TOPIC_PUMP_OFF, MQTT_QOS);
  mqttClient.subscribe(TOPIC_PUMP_EMERGENCY, MQTT_QOS);

  publishDeviceStatus();
}

// =========================================
// CALLBACK MQTT
// =========================================
void mqttCallback(char* topic, byte* payload, unsigned int length) {
  String message;
  message.reserve(length);
  for (unsigned int i = 0; i < length; i++) {
    message += (char)payload[i];
  }

  Serial.print("MQTT [");
  Serial.print(topic);
  Serial.print("] ");
  Serial.println(message);

  String t(topic);

  if (t == TOPIC_CONFIG) {
    applyConfigPayload(message);
  } else if (t == TOPIC_PUMP_ON) {
    handlePumpCommand("on", message);
  } else if (t == TOPIC_PUMP_OFF) {
    handlePumpCommand("off", message);
  } else if (t == TOPIC_PUMP_EMERGENCY) {
    handlePumpCommand("emergency_stop", message);
  }
}

// =========================================
// TERAPKAN KONFIGURASI LENGKAP
// =========================================
void applyConfigPayload(const String& message) {
  DynamicJsonDocument doc(1024);
  DeserializationError error = deserializeJson(doc, message);

  if (error) {
    Serial.print("Config JSON invalid: ");
    Serial.println(error.c_str());
    return;
  }

  // Full payload wajib punya mode. Tolak pesan parsial/asing.
  if (!doc.containsKey("mode")) {
    Serial.println("Config ditolak: field mode tidak ada.");
    return;
  }

  String requestedUid = doc["device_uid"] | "";
  if (requestedUid.length() > 0 && requestedUid != String(DEVICE_UID)) {
    Serial.println("Config ditolak: device_uid tidak cocok.");
    return;
  }

  bool newModeAutomatic = modeAutomatic;
  String mode = doc["mode"] | "";
  if (mode == "manual") {
    newModeAutomatic = false;
  } else if (mode == "automatic") {
    newModeAutomatic = true;
  } else {
    Serial.println("Config ditolak: mode harus manual/automatic.");
    return;
  }

  int newThresholdOn = doc.containsKey("threshold_on") ? doc["threshold_on"].as<int>() : thresholdOn;
  int newThresholdOff = doc.containsKey("threshold_off") ? doc["threshold_off"].as<int>() : thresholdOff;

  if (newThresholdOn < 0 || newThresholdOn > 100 || newThresholdOff < 0 || newThresholdOff > 100) {
    Serial.println("Config ditolak: threshold di luar 0..100.");
    return;
  }
  if (newThresholdOn >= newThresholdOff) {
    Serial.println("Config ditolak: threshold_on harus < threshold_off.");
    return;
  }

  int newDryAdc = dryAdc;
  int newWetAdc = wetAdc;
  if (doc.containsKey("dry_adc")) newDryAdc = doc["dry_adc"].as<int>();
  else if (doc.containsKey("soil_adc_dry")) newDryAdc = doc["soil_adc_dry"].as<int>();
  if (doc.containsKey("wet_adc")) newWetAdc = doc["wet_adc"].as<int>();
  else if (doc.containsKey("soil_adc_wet")) newWetAdc = doc["soil_adc_wet"].as<int>();
  if (newDryAdc == newWetAdc || abs(newDryAdc - newWetAdc) < 50) {
    Serial.println("Config ditolak: kalibrasi ADC tidak valid.");
    return;
  }

  unsigned long newMaxDuration = maxPumpDuration;
  unsigned long newMinInterval = minIrrigationInterval;
  unsigned long newOfflineTimeout = offlineTimeout;
  unsigned long newReadInterval = sensorReadInterval;
  unsigned long newSendInterval = dataSendInterval;

  if (doc.containsKey("max_pump_duration")) newMaxDuration = doc["max_pump_duration"].as<unsigned long>();
  else if (doc.containsKey("pump_max_duration")) newMaxDuration = doc["pump_max_duration"].as<unsigned long>();

  if (doc.containsKey("min_irrigation_interval")) newMinInterval = doc["min_irrigation_interval"].as<unsigned long>();
  else if (doc.containsKey("min_interval")) newMinInterval = doc["min_interval"].as<unsigned long>();

  if (doc.containsKey("offline_timeout")) newOfflineTimeout = doc["offline_timeout"].as<unsigned long>();

  if (doc.containsKey("sensor_read_interval")) newReadInterval = doc["sensor_read_interval"].as<unsigned long>();

  if (doc.containsKey("data_send_interval")) newSendInterval = doc["data_send_interval"].as<unsigned long>();
  else if (doc.containsKey("data_publish_interval")) newSendInterval = doc["data_publish_interval"].as<unsigned long>();

  if (newMaxDuration == 0 || newReadInterval == 0 || newSendInterval == 0) {
    Serial.println("Config ditolak: interval/durasi tidak valid.");
    return;
  }

  // Terapkan setelah seluruh nilai tervalidasi.
  modeAutomatic = newModeAutomatic;
  thresholdOn = newThresholdOn;
  thresholdOff = newThresholdOff;
  maxPumpDuration = newMaxDuration;
  minIrrigationInterval = newMinInterval;
  offlineTimeout = newOfflineTimeout;
  sensorReadInterval = newReadInterval;
  dataSendInterval = newSendInterval;
  dryAdc = newDryAdc;
  wetAdc = newWetAdc;
  configVersion = doc["config_version"] | configVersion;

  // Config baru = pemulihan aman dari emergency stop.
  // Operator harus sengaja menyimpan pengaturan / mengganti mode di dashboard.
  emergencyStopped = false;
  manualPumpRequest = false;
  applyPumpState(false, nullptr);

  Serial.print("Config diterapkan. Mode=");
  Serial.print(modeAutomatic ? "automatic" : "manual");
  Serial.print(" version=");
  Serial.println(configVersion);

  publishDeviceStatus();

  // Terapkan segera setelah config masuk.
  if (sensorSoilOK) kontrolPompa();
}

// =========================================
// PERINTAH POMPA
// =========================================
void handlePumpCommand(const char* command, const String& message) {
  String commandUid = "";
  DynamicJsonDocument doc(384);

  if (!deserializeJson(doc, message)) {
    commandUid = doc["command_uid"] | "";
  }

  if (strcmp(command, "on") == 0) {
    if (emergencyStopped) {
      Serial.println("ON diabaikan: emergency stop aktif.");
      kirimAck(commandUid, "failed", "Emergency stop aktif.");
      return;
    }
    if (modeAutomatic) {
      Serial.println("ON diabaikan: mode otomatis.");
      kirimAck(commandUid, "failed", "Perintah ON hanya untuk mode manual.");
      return;
    }

    manualPumpRequest = true;
    applyPumpState(true, "manual_on");
    kirimAck(commandUid, "executed", nullptr);

  } else if (strcmp(command, "off") == 0) {
    manualPumpRequest = false;
    applyPumpState(false, "manual_off");
    kirimAck(commandUid, "executed", nullptr);

  } else if (strcmp(command, "emergency_stop") == 0) {
    emergencyStopped = true;
    manualPumpRequest = false;
    applyPumpState(false, "emergency_stop");

    // Pastikan backend selalu tahu emergency, termasuk bila pompa memang
    // sudah OFF (mis. sesi aktif perlu ditutup sebagai emergency_stopped).
    pendingPumpReason = "emergency_stop";
    telemetryNowRequested = true;

    Serial.println("EMERGENCY STOP AKTIF.");
    kirimAck(commandUid, "executed", nullptr);
  }
}

// =========================================
// HTTP KE BACKEND (opsional)
// =========================================
static bool httpPostJson(const String& path, const String& body) {
#if ENABLE_HTTP_TELEMETRY
  if (WiFi.status() != WL_CONNECTED) return false;

  HTTPClient http;
  String url = String(API_BASE_URL) + path;

  http.begin(url);
  http.setTimeout(HTTP_TIMEOUT_MS);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("X-API-KEY", DEVICE_API_KEY);
  http.addHeader("X-Device-Uid", DEVICE_UID);

  int code = http.POST(body);
  String response = http.getString();
  http.end();

  Serial.print("HTTP POST ");
  Serial.print(path);
  Serial.print(" -> ");
  Serial.println(code);

  if (code < 200 || code >= 300) {
    Serial.println(response);
    return false;
  }
  return true;
#else
  (void)path;
  (void)body;
  return false;
#endif
}

static String currentIsoTimestamp() {
  time_t now = time(nullptr);
  if (now < 1700000000) return ""; // belum sinkron NTP
  struct tm timeinfo;
  if (!localtime_r(&now, &timeinfo)) return "";
  char buf[25];
  if (strftime(buf, sizeof(buf), "%Y-%m-%dT%H:%M:%S", &timeinfo) == 0) return "";
  return String(buf);
}

void kirimTelemetri() {
#if ENABLE_HTTP_TELEMETRY
  if (isnan(temperature) || isnan(humidity)) return;

  DynamicJsonDocument doc(768);
  doc["device_uid"] = DEVICE_UID;
  doc["temperature"] = temperature;
  doc["air_humidity"] = humidity;
  doc["soil_moisture"] = soilMoisture;
  doc["soil_adc_raw"] = adcSoil;
  doc["pump_status"] = pompa ? "ON" : "OFF";
  doc["irrigation_mode"] = modeAutomatic ? "automatic" : "manual";
  doc["firmware_version"] = FIRMWARE_VERSION;

  if (pendingPumpReason.length() > 0) {
    doc["pump_reason"] = pendingPumpReason;
  }

  String recordedAt = currentIsoTimestamp();
  if (recordedAt.length() > 0) {
    doc["recorded_at"] = recordedAt;
  }

  String body;
  serializeJson(doc, body);

  // Simpan alasan sampai backend benar-benar menerima reading.
  // Backend idempoten, jadi pengiriman ulang tidak membuat riwayat ganda.
  if (httpPostJson("/iot/readings", body)) {
    pendingPumpReason = "";
  }
#endif
}

void publishDeviceStatus() {
#if ENABLE_HTTP_TELEMETRY
  DynamicJsonDocument doc(384);
  doc["pump_actual_status"] = pompa;
  doc["active_mode"] = modeAutomatic ? "automatic" : "manual";
  doc["sensor_status"] = sensorSoilOK ? "ok" : "error";
  doc["applied_config_version"] = configVersion;

  String body;
  serializeJson(doc, body);
  httpPostJson("/iot/status", body);
#endif
}

void kirimAck(const String& commandUid, const char* status, const char* errorMessage) {
#if ENABLE_HTTP_TELEMETRY
  if (commandUid.length() == 0) return;

  DynamicJsonDocument doc(384);
  doc["status"] = status;
  doc["pump_actual_status"] = pompa;
  if (errorMessage != nullptr) {
    doc["error_message"] = errorMessage;
  }

  String body;
  serializeJson(doc, body);
  httpPostJson("/iot/commands/" + commandUid + "/ack", body);
#endif
}
