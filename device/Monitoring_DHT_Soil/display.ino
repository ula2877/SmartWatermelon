#include "config.h"

extern LiquidCrystal_I2C lcd;
extern int adcSoil;
extern int soilMoisture;
extern float temperature;
extern float humidity;
extern bool sensorSoilOK;
extern bool pompa;
extern bool modeAutomatic;
extern bool emergencyStopped;
extern unsigned int configVersion;
extern PubSubClient mqttClient;

// =========================================
// FUNGSI TAMPILAN LCD
// =========================================
void tampilLCD() {
  char baris1[17];
  char baris2[17];

  if (isnan(temperature) || isnan(humidity)) {
    snprintf(baris1, sizeof(baris1), "DHT22 ERROR");
  } else {
    snprintf(baris1, sizeof(baris1), "T:%.1fC   H:%.0f%%", temperature, humidity);
  }

  if (emergencyStopped) {
    snprintf(baris2, sizeof(baris2), "ESTOP      P:OFF");
  } else if (!sensorSoilOK) {
    snprintf(baris2, sizeof(baris2), "SOIL ERR   P:OFF");
  } else {
    snprintf(baris2, sizeof(baris2), "S:%3d%% %c  P:%s",
             soilMoisture,
             modeAutomatic ? 'A' : 'M',
             pompa ? "ON" : "OFF");
  }

  lcd.setCursor(0, 0);
  lcd.printf("%-16s", baris1);

  lcd.setCursor(0, 1);
  lcd.printf("%-16s", baris2);
}

// =========================================
// SERIAL MONITOR
// =========================================
void tampilSerial() {
  Serial.println("========================");
  Serial.print("ADC Soil        : ");
  Serial.println(adcSoil);
  Serial.print("Kelembapan Tanah: ");
  Serial.print(soilMoisture);
  Serial.println(" %");
  Serial.print("Temperatur      : ");
  Serial.print(temperature);
  Serial.println(" C");
  Serial.print("Kelembapan Udara: ");
  Serial.print(humidity);
  Serial.println(" %");
  Serial.print("Status Sensor   : ");
  Serial.println(sensorSoilOK ? "OK" : "ERROR");
  Serial.print("Mode            : ");
  Serial.println(modeAutomatic ? "AUTOMATIC" : "MANUAL");
  Serial.print("Status Pompa    : ");
  Serial.println(pompa ? "ON" : "OFF");
  Serial.print("Emergency       : ");
  Serial.println(emergencyStopped ? "AKTIF" : "tidak");
  Serial.print("Config version  : ");
  Serial.println(configVersion);
  Serial.print("WiFi / MQTT     : ");
  Serial.print(WiFi.status() == WL_CONNECTED ? "OK" : "DOWN");
  Serial.print(" / ");
  Serial.println(mqttClient.connected() ? "OK" : "DOWN");
  Serial.println("========================");
}
