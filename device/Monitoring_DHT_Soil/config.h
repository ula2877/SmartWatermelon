#ifndef CONFIG_H
#define CONFIG_H

#include <Arduino.h>
#include <Wire.h>
#include <LiquidCrystal_I2C.h>
#include <DHT.h>
#include <WiFi.h>
#include <PubSubClient.h>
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
#define WIFI_SSID     "GANTI_SSID_WIFI"
#define WIFI_PASSWORD "GANTI_PASSWORD_WIFI"

// =========================================
// MQTT (broker publik EMQX)
// =========================================
#define MQTT_BROKER  "broker.emqx.io"
#define MQTT_PORT    1883
#define MQTT_QOS     1

#define TOPIC_CONFIG          "smart-irrigation/config"
#define TOPIC_PUMP_ON         "smart-irrigation/pump/on"
#define TOPIC_PUMP_OFF        "smart-irrigation/pump/off"
#define TOPIC_PUMP_EMERGENCY  "smart-irrigation/pump/emergency-stop"

#define MQTT_CLIENT_PREFIX "smart-irrigation-esp32-"
#define MQTT_RECONNECT_MS  5000

// =========================================
// NTP (untuk recorded_at WIB)
// =========================================
#define NTP_SERVER_1      "pool.ntp.org"
#define NTP_SERVER_2      "time.nist.gov"
#define WIB_OFFSET_SECONDS (7 * 3600)

// =========================================
// BACKEND HTTP (opsional, untuk histori & status)
// =========================================
// Set 0 jika belum memakai backend HTTP.
#define ENABLE_HTTP_TELEMETRY 1
#define API_BASE_URL   "http://192.168.1.100:8000/api/v1"
#define DEVICE_UID     "ESP32-001"
#define DEVICE_API_KEY "smart-irrigation-device-key"
#define HTTP_TIMEOUT_MS 2500

#define FIRMWARE_VERSION "2.0.0-mqtt"

// =========================================
// DEFAULT KONFIGURASI (sebelum retained config diterima)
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
