#ifndef CONFIG_H
#define CONFIG_H

#include <Arduino.h>
#include <Wire.h>
#include <LiquidCrystal_I2C.h>
#include <DHT.h>
#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include <time.h>

// =========================================
// KONFIGURASI PIN ESP32
// =========================================
#define SOIL_PIN    35
#define DHT_PIN     32
#define RELAY_PIN   33
#define BUZZER_PIN  27

#define SDA_PIN     21
#define SCL_PIN     22

#define DHTTYPE DHT22

// =========================================
// WIFI
// =========================================
// GANTI dengan kredensial WiFi Anda.
#define WIFI_SSID     "smart"
#define WIFI_PASSWORD "smart123"

// =========================================
// NTP (untuk recorded_at WIB)
// =========================================
#define NTP_SERVER_1      "pool.ntp.org"
#define NTP_SERVER_2      "time.nist.gov"
#define WIB_OFFSET_SECONDS (7 * 3600)

// =========================================
// BACKEND HTTP
// =========================================
// Konfigurasi dan perintah pompa diterima dari response POST /iot/readings.
// Set 0 jika belum memakai backend HTTP.
#define ENABLE_HTTP_TELEMETRY 1
#define API_BASE_URL   "https://api.smartwatermelon.my.id/api/v1"
#define DEVICE_UID     "ESP32-001"
#define DEVICE_API_KEY "smart-irrigation-device-key"
#define HTTP_TIMEOUT_MS 10000

#define FIRMWARE_VERSION "2.1.0-http"

// =========================================
// DEFAULT KONFIGURASI (sebelum config dari server diterima)
// =========================================
static const bool          DEFAULT_MODE_AUTOMATIC       = true;
static const int           DEFAULT_THRESHOLD_ON         = 30;
static const int           DEFAULT_THRESHOLD_OFF        = 60;
static const unsigned long DEFAULT_MAX_PUMP_DURATION    = 120; // detik
static const unsigned long DEFAULT_MIN_INTERVAL         = 300; // detik
static const unsigned long DEFAULT_OFFLINE_TIMEOUT      = 60;  // detik
static const unsigned long DEFAULT_SENSOR_READ_INTERVAL = 10;  // detik
static const unsigned long DEFAULT_DATA_SEND_INTERVAL   = 10;  // detik
static const int           DEFAULT_DRY_ADC              = 3500;
static const int           DEFAULT_WET_ADC              = 1500;

// =========================================
// TIMER BUZZER
// =========================================
static const unsigned long durasiBeep = 150;
static const unsigned long jedaBeep   = 150;
static const unsigned long jedaSiklus = 1000;

#endif
