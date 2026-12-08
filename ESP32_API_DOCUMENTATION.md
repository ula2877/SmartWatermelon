# Dokumentasi API ESP32 - Smart Irrigation

## Base URL
- Lokal (development): `http://localhost:8000/api/v1`
- Produksi: `https://domain-anda.com/api/v1` (gunakan HTTPS)

## Autentikasi Perangkat
Semua endpoint `/iot/*` wajib menyertakan header API Key:

```http
X-API-KEY: YOUR_DEVICE_API_KEY
Content-Type: application/json
```

Opsional tapi direkomendasikan:
```http
X-Device-Uid: ESP32-001
```

Jika `X-Device-Uid` tidak dikirim, backend akan mencoba mengidentifikasi perangkat dari `device_uid` di body JSON, atau mencocokkan API key dengan perangkat terdaftar.

**Respons jika tidak valid:**
```json
{ "message": "API Key perangkat tidak valid atau perangkat tidak terdaftar." }
```
Status: `401 Unauthorized`

## Cara Mendapatkan/Membuat API Key Perangkat
1. Daftarkan perangkat di tabel `devices` (melalui seeder, admin DB, atau endpoint admin yang ditambahkan).
2. Simpan hash API key, bukan plain text. Contoh via Laravel Tinker:
```bash
php artisan tinker
```
```php
$device = \App\Models\Device::updateOrCreate(
  ['device_uid' => 'ESP32-001'],
  [
    'name' => 'ESP32 Kebun 1',
    'api_key_hash' => password_hash('API_KEY_RAHASIA_ANDA', PASSWORD_BCRYPT),
    'firmware_version' => '1.0.0',
  ]
);
app(\App\Services\IrrigationService::class)->ensureDefaults($device);
```
3. Gunakan `API_KEY_RAHASIA_ANDA` pada firmware ESP32 sebagai `X-API-KEY`.
4. **Jangan** menampilkan API key di frontend.

Default seeder membuat perangkat:
- `device_uid`: `ESP32-001`
- `API Key`: `smart-irrigation-device-key` (ganti di produksi!)

## 1. Kirim Data Sensor
**POST** `/iot/readings`

### Header
```http
X-API-KEY: smart-irrigation-device-key
Content-Type: application/json
```

### Body JSON
```json
{
  "device_uid": "ESP32-001",
  "temperature": 29.5,
  "air_humidity": 75.2,
  "soil_moisture": 35.4,
  "soil_adc_raw": 2450,
  "pump_status": "ON",
  "irrigation_mode": "automatic",
  "pump_reason": "threshold_on",
  "recorded_at": "2026-11-23T10:30:00+07:00"
}
```

### Validasi
- `temperature`: required, numeric, -20..80
- `air_humidity`: required, numeric, 0..100
- `soil_moisture`: required, numeric, 0..100
- `soil_adc_raw`: nullable, integer >= 0
- `pump_status`: required, boolean atau string `"ON"`/`"OFF"`
- `irrigation_mode`: required, `manual` atau `automatic`
- `pump_reason`: nullable, `manual_on`, `threshold_on`, `manual_off`, `threshold_off`, `max_duration`, atau `emergency_stop`
- `recorded_at`: nullable, date ISO8601 (waktu kejadian, bukan waktu server menerima request)

### Response Sukses (200)
```json
{
  "message": "Data diterima.",
  "data": {
    "id": 123,
    "temperature": 29.5,
    "air_humidity": 75.2,
    "soil_moisture": 35.4,
    "soil_adc_raw": 2450,
    "pump_status": false,
    "irrigation_mode": "automatic",
    "pump_reason": null,
    "recorded_at": "2026-11-23T03:30:00+00:00"
  },
  "settings": {
    "mode": "automatic",
    "threshold_on": 30,
    "threshold_off": 60,
    "max_pump_duration": 120,
    "min_irrigation_interval": 300,
    "sensor_read_interval": 10,
    "data_send_interval": 10,
    "offline_timeout": 60,
    "dry_adc": 3500,
    "wet_adc": 1500,
    "config_version": 3
  },
  "pump_command": {
    "command_uid": "uuid...",
    "command": "on",
    "source": "manual",
    "status": "pending",
    "requested_at": "2026-11-23T03:30:00.000000Z",
    "expires_at": "2026-11-23T03:31:00.000000Z"
  }
}
```

`settings` selalu dikirim. ESP32 cukup menerapkannya saat `config_version` berubah.
`pump_command` bernilai `null` jika tidak ada perintah pending. Perintah emergency stop
dikirim sebagai `command: "off"` dengan `source: "safety"`.

### Response Error Validasi (422)
```json
{
  "message": "The soil moisture field must be between 0 and 100.",
  "errors": { "soil_moisture": ["..."] }
}
```

### Riwayat Penyiraman Otomatis
Backend mencatat riwayat penyiraman dari transisi `pump_status` pada endpoint ini:

- `OFF -> ON`: membuat satu sesi baru (waktu mulai, mode, tanah awal, `pump_reason` mulai).
- `ON -> ON` dan `OFF -> OFF`: tidak membuat catatan baru.
- `ON -> OFF`: menutup sesi aktif (waktu selesai, durasi, tanah akhir, `pump_reason` selesai).
- `pump_reason = emergency_stop`: sesi ditutup dengan status `Emergency Stopped`.

Reading yang dikirim ulang / reconnect dengan `recorded_at` lebih lama diabaikan untuk
pembuatan riwayat (tetap disimpan sebagai histori sensor). Perintah pompa dan ACK bukan
bukti pompa sudah berubah; hanya reading aktual dari ESP32 yang dipakai.

## 2. Ambil Konfigurasi (opsional)
**GET** `/iot/config`

Firmware saat ini tidak memanggil endpoint ini karena konfigurasi sudah disertakan
pada response `POST /iot/readings`. Endpoint tetap tersedia untuk kebutuhan diagnostik.

### Response Sukses (200)
```json
{
  "data": {
    "mode": "automatic",
    "threshold_on": 30,
    "threshold_off": 60,
    "max_pump_duration": 120,
    "min_irrigation_interval": 300,
    "sensor_read_interval": 10,
    "data_send_interval": 10,
    "offline_timeout": 60,
    "dry_adc": 3500,
    "wet_adc": 1500,
    "config_version": 1
  }
}
```

## 3. Ambil Perintah Pompa Pending
**GET** `/iot/commands`

Mengembalikan perintah pending yang belum kedaluwarsa. Perintah safety/emergency diprioritaskan.

### Response Sukses (200)
```json
{
  "data": [
    {
      "command_uid": "uuid...",
      "command": "on",
      "source": "manual",
      "requested_at": "2026-11-23T03:30:00.000000Z",
      "expires_at": "2026-11-23T03:31:00.000000Z"
    }
  ]
}
```

## 4. Konfirmasi Eksekusi Perintah (ACK)
**POST** `/iot/commands/{command_uid}/ack`

### Body JSON
```json
{
  "status": "executed",
  "pump_actual_status": true,
  "error_message": null
}
```

`status`: `acknowledged` | `executed` | `failed`

### Response Sukses (200)
```json
{
  "data": {
    "command_uid": "uuid...",
    "status": "executed",
    "...": "..."
  }
}
```

## 5. Kirim Status Perangkat
**POST** `/iot/status`

### Body JSON
```json
{
  "pump_actual_status": true,
  "active_mode": "automatic",
  "sensor_status": "ok",
  "applied_config_version": 1
}
```

### Response Sukses (200)
```json
{ "message": "Status diterima." }
```

## Contoh cURL
```bash
curl -X POST http://localhost:8000/api/v1/iot/readings \
  -H "Content-Type: application/json" \
  -H "X-API-KEY: smart-irrigation-device-key" \
  -H "X-Device-Uid: ESP32-001" \
  -d '{
    "device_uid":"ESP32-001",
    "temperature":29.5,
    "air_humidity":75.2,
    "soil_moisture":35.4,
    "soil_adc_raw":2450,
    "pump_status":false,
    "irrigation_mode":"automatic",
    "recorded_at":"2026-11-23T10:30:00+07:00"
  }'
```

## Contoh Kode ESP32 (Arduino HTTPClient)
```cpp
#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>

const char* ssid = "WIFI_SSID";
const char* password = "WIFI_PASSWORD";
const char* serverUrl = "http://192.168.1.100:8000/api/v1/iot/readings";
const char* apiKey = "smart-irrigation-device-key";
const char* deviceUid = "ESP32-001";

void sendReading(float temperature, float airHumidity, float soilMoisture, int soilAdcRaw, bool pumpStatus, const char* mode) {
  if (WiFi.status() != WL_CONNECTED) return;

  HTTPClient http;
  http.begin(serverUrl);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("X-API-KEY", apiKey);
  http.addHeader("X-Device-Uid", deviceUid);

  StaticJsonDocument<256> doc;
  doc["device_uid"] = deviceUid;
  doc["temperature"] = temperature;
  doc["air_humidity"] = airHumidity;
  doc["soil_moisture"] = soilMoisture;
  doc["soil_adc_raw"] = soilAdcRaw;
  doc["pump_status"] = pumpStatus;
  doc["irrigation_mode"] = mode;
  doc["recorded_at"] = "2026-11-23T10:30:00+07:00"; // gunakan NTP/RTC untuk waktu nyata

  String body;
  serializeJson(doc, body);

  int httpCode = http.POST(body);
  String response = http.getString();
  Serial.printf("HTTP %d: %s\n", httpCode, response.c_str());
  http.end();
}
```

> Catatan: untuk produksi gunakan HTTPS, validasi sertifikat, dan NTP untuk `recorded_at`. Logika failsafe pompa (durasi maks, sensor invalid, emergency stop) harus tetap berjalan di ESP32 meskipun jaringan terputus.