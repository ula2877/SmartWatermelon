#include "config.h"

// Extern objects/vars defined in main
extern LiquidCrystal_I2C lcd;
extern DHT dht;

extern int adcSoil;
extern int soilMoisture;
extern float temperature;
extern float humidity;
extern bool sensorSoilOK;
extern int dryAdc;
extern int wetAdc;

// =========================================
// PEMBACAAN SENSOR SOIL MOISTURE
// =========================================
int bacaSoil() {
  long totalADC = 0;
  for (int i = 0; i < 20; i++) {
    totalADC += analogRead(SOIL_PIN);
  }
  return (int)(totalADC / 20);
}

// =========================================
// KONVERSI ADC KE PERSENTASE
// =========================================
int hitungKelembapan(int adc) {
  if (abs(dryAdc - wetAdc) < 50) return 0;

  int persen = map(
    adc,
    dryAdc,
    wetAdc,
    0,
    100
  );
  persen = constrain(persen, 0, 100);
  return persen;
}

// =========================================
// BACA SEMUA SENSOR (dipanggil dari loop)
// =========================================
void bacaSemuaSensor() {
  adcSoil = bacaSoil();
  sensorSoilOK = (adcSoil > 5 && adcSoil < 4090);
  soilMoisture = hitungKelembapan(adcSoil);

  temperature = dht.readTemperature();
  humidity = dht.readHumidity();
}
