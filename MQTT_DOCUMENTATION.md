# MQTT Integration – Smart Irrigation

Dokumen ini menjelaskan implementasi MQTT pada aplikasi Smart Irrigation:
konfigurasi tersimpan di database, sinkronisasi konfigurasi + mode, dan kontrol
pompa dari dashboard.

## 1. Hasil Audit Sebelum Perubahan

| Area | Kondisi awal |
|---|---|
| Frontend | Belum ada koneksi/publish MQTT. Pengaturan hanya mengirim HTTP ke backend. |
| Backend | Belum ada library/client MQTT, topic, atau service publish. |
| Database | `irrigation_settings` sudah menyimpan seluruh konfigurasi per perangkat. |
| API | `PUT /api/v1/irrigation/settings`, `POST /api/v1/pump/control`, `POST /api/v1/pump/emergency-stop` sudah ada. |
| Firmware | Belum ada WiFi/MQTT/HTTP. Kontrol pompa masih otomatis lokal dengan konstanta di `config.h`. |

Karena belum ada implementasi MQTT sama sekali, integrasi dibuat baru tanpa
menduplikasi penyimpanan konfigurasi: **database tetap menjadi sumber kebenaran**,
lalu backend mem-publish hasilnya ke broker.

## 2. Arsitektur

```text
Dashboard (React)
   │  HTTP + Sanctum
   ▼
Laravel API
   ├─ simpan/perbarui irrigation_settings (MySQL)
   ├─ verifikasi publish QoS 1 (menunggu PUBACK)
   ▼
broker.emqx.io
   ├─ smart-irrigation/config            (retain true)
   ├─ smart-irrigation/pump/on           (retain false)
   ├─ smart-irrigation/pump/off          (retain false)
   └─ smart-irrigation/pump/emergency-stop (retain false)
   ▼
ESP32 (subscribe ke 4 topic)
   ├─ menerapkan konfigurasi + mode
   ├─ kontrol relay lokal (manual/otomatis + failsafe)
   └─ POST status/ack ke backend (opsional, untuk sinkronisasi dashboard)
```

Frontend **tidak** terhubung langsung ke broker. Semua publish dilakukan backend
agar kredensial broker tidak pernah masuk ke browser dan agar hasil publish bisa
diverifikasi sebelum UI menampilkan sukses.

## 3. Topic Final (tepat 4 topic)

| No | Fungsi | Topic | QoS | Retain | Payload |
|---|---|---|---|---|---|
| 1 | Konfigurasi + mode | `smart-irrigation/config` | 1 | `true` | JSON konfigurasi lengkap |
| 2 | Nyalakan pompa | `smart-irrigation/pump/on` | 1 | `false` | JSON perintah |
| 3 | Matikan pompa | `smart-irrigation/pump/off` | 1 | `false` | JSON perintah |
| 4 | Emergency stop | `smart-irrigation/pump/emergency-stop` | 1 | `false` | JSON perintah |

Tidak ada topic terpisah untuk mode manual/otomatis. Mode selalu ikut di topic
`smart-irrigation/config`.

## 4. Payload Konfigurasi

Nama field mengikuti kolom database dan firmware saat ini:

```json
{
  "device_uid": "ESP32-001",
  "mode": "automatic",
  "threshold_on": 30,
  "threshold_off": 60,
  "max_pump_duration": 120,
  "min_irrigation_interval": 300,
  "offline_timeout": 60,
  "sensor_read_interval": 10,
  "data_send_interval": 10,
  "dry_adc": 3500,
  "wet_adc": 1500,
  "config_version": 23,
  "updated_at": "2026-12-07T03:28:49+00:00"
}
```

| Field | Arti |
|---|---|
| `device_uid` | Perangkat pemilik konfigurasi; firmware mengabaikan payload untuk UID lain. |
| `mode` | `manual` atau `automatic`. |
| `threshold_on` | Pompa ON bila kelembaban tanah `<=` nilai ini (mode otomatis). |
| `threshold_off` | Pompa OFF bila kelembaban tanah `>=` nilai ini. |
| `max_pump_duration` | Batas durasi pompa (detik). |
| `min_irrigation_interval` | Jeda minimal antar penyiraman (detik). |
| `offline_timeout` | Batas offline perangkat (detik). |
| `sensor_read_interval` | Interval baca sensor (detik). |
| `data_send_interval` | Interval kirim data/telemetri (detik). |
| `dry_adc` / `wet_adc` | Kalibrasi ADC tanah kering/basah. |
| `config_version` | Naik setiap penyimpanan; dipakai untuk status sinkronisasi. |
| `updated_at` | Waktu update konfigurasi dari server. |

Payload **selalu lengkap**, bukan hanya field yang berubah. Firmware juga menerima
alias mengikuti contoh spesifikasi (`pump_max_duration`, `min_interval`,
`data_publish_interval`, `soil_adc_dry`, `soil_adc_wet`) agar kompatibel.

## 5. Payload Perintah Pompa

Topic ON:

```json
{
  "command": "on",
  "command_uid": "48f4c9bb-fb79-4fb9-99f2-a9456155d3cf",
  "requested_at": "2026-12-07T03:28:44+00:00"
}
```

Topic OFF:

```json
{
  "command": "off",
  "command_uid": "90f8c19e-e01b-4655-ba8a-ceca4c7649f8",
  "requested_at": "2026-12-07T03:28:46+00:00"
}
```

Topic Emergency Stop:

```json
{
  "command": "emergency_stop",
  "command_uid": "1fab721f-a5c3-4f90-b52d-c74514e28096",
  "requested_at": "2026-12-07T03:28:47+00:00"
}
```

`command_uid` dipakai firmware untuk `POST /api/v1/iot/commands/{uid}/ack`.

## 6. Alur Simpan Pengaturan

1. User menekan **Simpan Pengaturan**.
2. Frontend memanggil `PUT /api/v1/irrigation/settings` (auth Sanctum).
3. Backend memvalidasi input.
4. Backend menyimpan ke `irrigation_settings` dan menaikkan `config_version`.
5. Backend publish payload lengkap ke `smart-irrigation/config` (QoS 1, retain true).
6. Backend menunggu **PUBACK** dari broker. Publish baru dianggap sukses jika
   antrean QoS 1 kosong (pesan dikonfirmasi broker).
7. Respons sukses hanya dikirim jika publish terkonfirmasi. Jika broker gagal,
   API mengembalikan **HTTP 502** dengan `mqtt_published: false`, dan UI
   menampilkan error (bukan sukses).

Catatan: karena database disimpan sebelum publish, bila publish gagal pengaturan
tetap tersimpan di database. Pesan error menjelaskan kondisi ini agar user dapat
mencoba mengirim ulang.

## 7. Alur Ubah Mode

Switch Manual/Otomatis di dashboard memanggil endpoint pengaturan yang sama dengan
payload **seluruh konfigurasi terbaru** dari database, hanya nilai `mode` yang
diubah. Frontend tidak pernah mengirim `{ "mode": "manual" }` saja, sehingga
retained message di broker selalu berisi konfigurasi lengkap.

Publish hanya terjadi dari aksi user (`onChange`), bukan saat render/polling.
Switch dinonaktifkan selama request berjalan untuk mencegah publish ganda.

## 8. Alur Kontrol Pompa

| Tombol | Endpoint | Topic | Retain |
|---|---|---|---|
| Nyalakan Pompa | `POST /api/v1/pump/control` `{command:"on"}` | `smart-irrigation/pump/on` | false |
| Matikan Pompa | `POST /api/v1/pump/control` `{command:"off"}` | `smart-irrigation/pump/off` | false |
| Emergency Stop | `POST /api/v1/pump/emergency-stop` | `smart-irrigation/pump/emergency-stop` | false |

Backend tetap mencatat `pump_commands` (pending/executed/failed). Jika publish
gagal, command ditandai `failed` dan API mengembalikan 502.

## 9. Perilaku Firmware ESP32

File firmware: `device/Monitoring_DHT_Soil/`

- `config.h` – pin, WiFi, broker, topic, default konfigurasi.
- `mqtt.ino` – koneksi/reconnect, subscribe, parsing config, perintah, HTTP telemetry.
- `control.ino` – relay, mode manual/otomatis, hysteresis, batas durasi, emergency.
- `sensors.ino` – kalibrasi ADC runtime dari konfigurasi.
- `display.ino` – LCD menampilkan mode/emergency.

Perilaku utama:

1. Reconnect WiFi dan MQTT otomatis (non-blocking, backoff 5 detik).
2. Setelah connect, subscribe ke keempat topic dengan QoS 1.
3. Retained config langsung diterima broker dan diterapkan.
4. Command ON/OFF/Emergency **tidak retained**, jadi tidak diulang saat reconnect.
5. Mode manual: ON hanya dijalankan bila `mode=manual` dan tidak emergency.
6. Mode otomatis: pompa ON bila tanah kering (`<= threshold_on`) dan jeda minimal
   terpenuhi; OFF bila `>= threshold_off`; ada batas durasi maksimal.
7. Emergency stop:
   - langsung mematikan relay,
   - mengunci pompa OFF,
   - mengabaikan perintah ON,
   - **reset** hanya saat menerima config lengkap baru (simpan pengaturan atau
     ubah mode dari dashboard). Ini adalah mekanisme pemulihan yang disengaja.
8. Firmware mengirim telemetri/status/ack ke backend HTTP bila
   `ENABLE_HTTP_TELEMETRY=1` (opsional, untuk histori & status dashboard).

### Konfigurasi firmware

Edit `device/Monitoring_DHT_Soil/config.h`:

```cpp
#define WIFI_SSID     "SSID_WIFI_ANDA"
#define WIFI_PASSWORD "PASSWORD_WIFI_ANDA"

#define API_BASE_URL   "http://IP_LAPTOP_ANDA:8000/api/v1"
#define DEVICE_UID     "ESP32-001"
#define DEVICE_API_KEY "smart-irrigation-device-key"
```

Library Arduino yang dibutuhkan:

- `PubSubClient` (Nick O'Leary)
- `ArduinoJson` (Benoit Blanchon)
- `DHT sensor library` + `Adafruit Unified Sensor`
- `LiquidCrystal_I2C`

## 10. Konfigurasi Backend

`backend/.env`:

```env
MQTT_ENABLED=true
MQTT_HOST=broker.emqx.io
MQTT_PORT=1883
MQTT_USERNAME=
MQTT_PASSWORD=
MQTT_TLS=false
MQTT_CLIENT_ID_PREFIX=smart-irrigation-backend
MQTT_TOPIC_CONFIG=smart-irrigation/config
MQTT_TOPIC_PUMP_ON=smart-irrigation/pump/on
MQTT_TOPIC_PUMP_OFF=smart-irrigation/pump/off
MQTT_TOPIC_PUMP_EMERGENCY=smart-irrigation/pump/emergency-stop
MQTT_CONNECT_TIMEOUT=5
MQTT_SOCKET_TIMEOUT=5
MQTT_PUBLISH_TIMEOUT=5
```

Install dependency (sudah ditambahkan ke `composer.json`):

```bash
cd backend
composer require php-mqtt/client
php artisan config:clear
```

## 11. Keamanan dan Batasan Broker Publik

- `broker.emqx.io` **tanpa autentikasi** dan topic bersifat publik. Siapa pun yang
  tahu topic dapat membaca/menulis.
- Jangan pernah mengirim password/kredensial ke payload MQTT. Kredensial broker
  hanya ada di `.env` backend.
- Untuk produksi: gunakan broker privat + autentikasi + ACL, dan pertimbangkan
  prefix topic unik, misalnya `smart-irrigation/<installation-id>/config`.
- Spesifikasi meminta tepat 4 topic global, sehingga beberapa instalasi yang
  memakai broker publik dan topic sama dapat saling menimpa retained config.
- Retained message dapat dihapus pengguna lain (publish payload kosong dengan
  retain true). Jika perangkat tidak menerima config saat connect, simpan ulang
  pengaturan dari dashboard.
- MQTT bukan pengganti pengaman keras: emergency stop perangkat keras/fisik tetap
  disarankan.

## 12. Hasil Pengujian

Pengujian dilakukan dengan broker `broker.emqx.io:1883`, MQTT Explorer
substitute (Python paho-mqtt), database MySQL `smart_irrigation`, dan API Laravel.

| No | Pengujian | Hasil |
|---|---|---|
| 1 | Simpan pengaturan | `200`, DB `config_version` naik, MQTT publish terkonfirmasi |
| 2 | Payload konfigurasi | Lengkap: mode + seluruh field + `config_version` |
| 3 | Retained config | Subscriber baru menerima `smart-irrigation/config` dengan `retain=True` |
| 4 | Mode manual | Payload lengkap dengan `"mode":"manual"` |
| 5 | Mode otomatis | Payload lengkap dengan `"mode":"automatic"` |
| 6 | Nyalakan pompa | Topic `pump/on`, QoS 1, `retain=False` |
| 7 | Matikan pompa | Topic `pump/off`, QoS 1, `retain=False` |
| 8 | Emergency stop | Topic `pump/emergency-stop`, QoS 1, `retain=False` |
| 9 | Reconnect ESP32 | Subscribe ulang 4 topic + retained config; command tidak diulang (retain false) |
| 10 | Broker terputus | API `502`, `mqtt_published:false`, UI error; DB tetap tersimpan |
| 11 | Refresh halaman | `GET /irrigation/settings` dan dashboard membaca database, tanpa publish otomatis |

Contoh hasil subscriber baru (hanya config yang retained):

```text
CONNECTED 0
MSG topic=smart-irrigation/config qos=1 retain=True payload={"device_uid":"ESP32-001","mode":"automatic",...}
DONE
```

Tidak ada `pump/on`, `pump/off`, atau `pump/emergency-stop` yang dikirim ulang ke
subscriber baru, membuktikan perintah kontrol tidak retained.

## 13. Kendala / Catatan

- Firmware belum diuji compile/flash pada board fisik dalam sesi ini; verifikasi
  dilakukan pada level kode dan kontrak topic/payload.
- Publish backend membuka koneksi MQTT singkat per aksi user (bukan per render
  atau polling dashboard). Ini disengaja agar hasil publish bisa diverifikasi
  secara sinkron; tidak ada koneksi persisten di PHP request-response.
- `ENABLE_HTTP_TELEMETRY` memakai `API_BASE_URL` yang harus disesuaikan dengan IP
  backend. Bila backend tidak terjangkau, telemetri HTTP gagal tetapi kontrol
  MQTT tetap berjalan.
- Mode otomatis tetap memiliki evaluasi cadangan di backend (kode lama), namun
  eksekusi relay yang sebenarnya ada di firmware. Firmware adalah pelaksana
  kontrol utama untuk mode otomatis.
