#include "config.h"

// =========================================
// INISIALISASI LCD DAN DHT22
// =========================================
LiquidCrystal_I2C lcd(0x27, 16, 2);
DHT dht(DHT_PIN, DHTTYPE);

// =========================================
// VARIABEL SENSOR
// =========================================
int adcSoil = 0;
int soilMoisture = 0;

float temperature = 0;
float humidity = 0;

bool pompa = false;
bool sensorSoilOK = false;

// =========================================
// VARIABEL KONFIGURASI (dari MQTT)
// =========================================
bool modeAutomatic = DEFAULT_MODE_AUTOMATIC;
int thresholdOn = DEFAULT_THRESHOLD_ON;
int thresholdOff = DEFAULT_THRESHOLD_OFF;
unsigned long maxPumpDuration = DEFAULT_MAX_PUMP_DURATION;
unsigned long minIrrigationInterval = DEFAULT_MIN_INTERVAL;
unsigned long offlineTimeout = DEFAULT_OFFLINE_TIMEOUT;
unsigned long sensorReadInterval = DEFAULT_SENSOR_READ_INTERVAL;
unsigned long dataSendInterval = DEFAULT_DATA_SEND_INTERVAL;
int dryAdc = DEFAULT_DRY_ADC;
int wetAdc = DEFAULT_WET_ADC;
unsigned int configVersion = 0;

// =========================================
// STATE KONTROL / KESELAMATAN
// =========================================
bool emergencyStopped = false;
bool manualPumpRequest = false;
bool hasPumpStoppedAt = false;
unsigned long lastPumpStoppedAt = 0;

// Alasan perubahan status pompa. Dikirim pada reading berikutnya
// (hanya ketika status pompa benar-benar berubah, atau emergency stop).
String pendingPumpReason = "";
bool telemetryNowRequested = false;

// =========================================
// VARIABEL TIMER
// =========================================
unsigned long previousSensor = 0;
unsigned long lastTelemetryAt = 0;
unsigned long lastMqttAttempt = 0;
bool firstReading = true;

unsigned long waktuMulaiPompa = 0; // dipakai juga oleh buzzer.ino

// =========================================
// KONEKSI
// =========================================
WiFiClient wifiClient;
PubSubClient mqttClient(wifiClient);
String deviceUid = DEVICE_UID;

// Forward declarations (tab lain di-sketch ini)
void buzzerStartup();
void kontrolBuzzer();
void bacaSemuaSensor();
void kontrolPompa();
void tampilLCD();
void tampilSerial();

void ensureWifi();
void ensureMqtt();
void mqttCallback(char* topic, byte* payload, unsigned int length);
void applyConfigPayload(const String& message);
void handlePumpCommand(const char* command, const String& message);
void publishDeviceStatus();
void kirimTelemetri();
void kirimAck(const String& commandUid, const char* status, const char* errorMessage);
void applyPumpState(bool on, const char* reason);
bool pumpMaxDurationReached();

// =========================================
// SETUP
// =========================================
void setup() {
  Serial.begin(115200);

  pinMode(SOIL_PIN, INPUT);
  pinMode(RELAY_PIN, OUTPUT);
  pinMode(BUZZER_PIN, OUTPUT);

  digitalWrite(RELAY_PIN, LOW);
  digitalWrite(BUZZER_PIN, LOW);

  analogReadResolution(12);
  analogSetPinAttenuation(SOIL_PIN, ADC_11db);

  dht.begin();

  // Sinkronisasi jam WIB agar reading membawa recorded_at yang benar.
  configTime(WIB_OFFSET_SECONDS, 0, NTP_SERVER_1, NTP_SERVER_2);

  Wire.begin(SDA_PIN, SCL_PIN);
  lcd.init();
  lcd.backlight();

  lcd.setCursor(0, 0);
  lcd.print(" SMART FARMING ");
  lcd.setCursor(0, 1);
  lcd.print(" INITIALIZING.. ");

  buzzerStartup();

  // ID unik perangkat, aman dari benturan client MQTT.
  uint64_t chipId = ESP.getEfuseMac();
  deviceUid = String(DEVICE_UID) + "-" + String((uint32_t)(chipId & 0xFFFFFF), HEX);

  WiFi.mode(WIFI_STA);
  ensureWifi();

  mqttClient.setServer(MQTT_BROKER, MQTT_PORT);
  mqttClient.setCallback(mqttCallback);
  mqttClient.setKeepAlive(30);
  mqttClient.setBufferSize(1024);

  delay(1500);
  lcd.clear();

  Serial.println("SMART FARMING SYSTEM READY (MQTT)");
  Serial.print("Client ID: ");
  Serial.println(MQTT_CLIENT_PREFIX + deviceUid);
}

// =========================================
// LOOP (non-blocking)
// =========================================
void loop() {
  unsigned long currentMillis = millis();

  ensureWifi();
  ensureMqtt();
  mqttClient.loop();

  if (firstReading || (currentMillis - previousSensor >= sensorReadInterval * 1000UL)) {
    previousSensor = currentMillis;
    firstReading = false;

    bacaSemuaSensor();
    kontrolPompa();
    tampilLCD();
    tampilSerial();
  }

  kontrolBuzzer();

  // Kirim reading segera setelah status pompa berubah supaya transisi
  // singkat (ON lalu OFF) tetap tercatat oleh backend.
  if (telemetryNowRequested) {
    telemetryNowRequested = false;
    lastTelemetryAt = millis();
    kirimTelemetri();
  }

  if (millis() - lastTelemetryAt >= dataSendInterval * 1000UL) {
    lastTelemetryAt = millis();
    kirimTelemetri();
  }
}
