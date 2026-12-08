# Smart Irrigation - Monitoring & Kontrol Penyiraman IoT

Aplikasi web dashboard monitoring dan kontrol penyiraman tanaman berbasis IoT (Laravel + React Vite + MySQL).

## Fitur Utama
- Monitoring real-time suhu udara, kelembaban udara, kelembaban tanah.
- Grafik historis sensor (Recharts) dengan filter rentang waktu.
- Histori sensor + filter + pagination server-side + export Excel (.xlsx).
- Riwayat penyiraman + filter + export Excel.
- Kontrol pompa manual ON/OFF dan mode otomatis berbasis threshold + hysteresis.
- Emergency stop, batas durasi pompa, status pending/ack/executed/failed.
- Pengaturan irigasi/monitoring/kalibrasi ADC tanah per perangkat.
- Halaman perangkat IoT (status online/offline, last seen, config sync).
- API khusus ESP32 dengan autentikasi `X-API-KEY` + `X-Device-Uid`.
- Sinkronisasi konfigurasi & mode ke ESP32 melalui response `POST /iot/readings`.
- Kontrol pompa ON, OFF, dan Emergency Stop melalui antrean perintah yang diterima ESP32 pada response `POST /iot/readings`.

## Tech Stack
- **Frontend**: React + Vite + TypeScript, Tailwind CSS, Ant Design, Recharts, Axios, Zustand, Lucide React, Day.js.
- **Backend**: Laravel (REST API), Eloquent, Migrations, Sanctum, Maatwebsite Excel.
- **Database**: MySQL (`smart_irrigation`).

## Struktur Project
```text
smart-irrigation/
├── backend/    # Laravel REST API
├── frontend/   # React Vite dashboard
└── README.md
```

## Prasyarat
- PHP 8.2+ (ekstensi: pdo_mysql, mbstring, openssl, gd, zip)
- Composer
- Node.js 20+ & npm
- MySQL/MariaDB

## Instalasi

### 1. Database
Buat database MySQL:
```sql
CREATE DATABASE smart_irrigation CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

### 2. Backend (Laravel)
```bash
cd backend
cp .env.example .env   # Windows: copy .env.example .env
composer install
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve --host=127.0.0.1 --port=8000
```

Backend berjalan di `http://localhost:8000`.

### 3. Frontend (React Vite)
```bash
cd frontend
cp .env.example .env   # Windows: copy .env.example .env
npm install
npm run dev
```

Frontend berjalan di `http://localhost:5173` (proxy `/api` ke backend).

## Akun Demo
- Email: `admin@smart-irrigation.local`
- Password: `smart123`

## Sinkronisasi Konfigurasi & Perintah

Aplikasi **tidak menggunakan MQTT**. Backend dan ESP32 hanya berkomunikasi lewat HTTP API.

- Pengaturan yang disimpan di dashboard langsung masuk ke database (`config_version` bertambah).
- Setiap kali ESP32 mengirim `POST /iot/readings`, response berisi:
  - `settings`: konfigurasi terbaru (mode, threshold, interval, kalibrasi ADC, `config_version`).
  - `pump_command`: perintah pompa pending (ON/OFF/emergency stop), bila ada.
- ESP32 hanya menerapkan `settings` jika `config_version` berubah.
- Perintah pompa dikirim lewat response yang sama; ESP32 mengirim ACK ke `/iot/commands/{command_uid}/ack`.

## Beralih ke Perangkat Fisik (ESP32)
1. Daftarkan perangkat nyata di tabel `devices` dengan `device_uid` dan `api_key_hash` (bcrypt dari API key perangkat).
2. Pastikan ESP32 mengirim header:
   - `X-API-KEY: <api-key-asli>`
   - `X-Device-Uid: <device_uid>`
3. ESP32 memanggil endpoint IoT (lihat di bawah) dan menerima konfigurasi/perintah dari response `POST /iot/readings`.
4. Backend tidak mempercayai `device_uid` di payload saja; autentikasi wajib lewat header API key.
5. Gunakan HTTPS di produksi.

## API Endpoint (Ringkas)

Base: `/api/v1`

### Dashboard / Sensor
- `GET /dashboard` - data dashboard terkini
- `GET /sensors/latest`
- `GET /sensors/history?device_id=&start_date=&end_date=&page=&per_page=&sort_by=&sort_direction=&pump_status=&irrigation_mode=`
- `GET /sensors/chart?range=1h|6h|24h|7d|30d|custom&start_date=&end_date=`
- `GET /sensors/export` (xlsx, mengikuti filter)

### Kontrol Pompa (auth:sanctum)
- `GET /pump/status`
- `POST /pump/control` body: `{ "device_id":1, "command":"on|off" }`
- `POST /pump/emergency-stop` body: `{ "device_id":1 }`

### Pengaturan
- `GET /irrigation/settings`
- `PUT /irrigation/settings` (auth:sanctum)

### Riwayat Penyiraman
- `GET /irrigation/logs` (filter: `start_date`, `end_date`, `mode`, `status`, `page`, `per_page`)
- `GET /irrigation/export` (xlsx, mengikuti filter)

Riwayat penyiraman dibuat **otomatis di backend** dari perubahan `pump_status`
pada `/iot/readings`, bukan dari ACK perintah:

- `OFF -> ON` membuat satu sesi `active` (waktu mulai, mode, tanah awal, penyebab mulai).
- `ON -> ON` dan `OFF -> OFF` tidak membuat catatan baru.
- `ON -> OFF` menutup sesi (waktu selesai, durasi, tanah akhir, penyebab selesai).
- `pump_reason = emergency_stop` menutup sesi dengan status `emergency_stopped`.

Nilai `pump_reason`: `manual_on`, `threshold_on`, `manual_off`, `threshold_off`,
`max_duration`, `emergency_stop` (nullable untuk reading tanpa perubahan status).

### Perangkat
- `GET /devices`
- `GET /devices/{id}`

### Auth
- `POST /auth/login` `{email,password}`
- `GET /auth/me` (auth:sanctum)
- `POST /auth/logout` (auth:sanctum)

## API Khusus ESP32 (device.auth)

Header wajib: `X-API-KEY`, `X-Device-Uid`

### POST `/iot/readings`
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

`pump_status` menerima boolean (`true`/`false`) maupun string `"ON"`/`"OFF"`.
`pump_reason` hanya wajib/berisi saat status pompa berubah; gunakan `null` atau
hilangkan field pada reading biasa. Setiap transisi `OFF -> ON` / `ON -> OFF`
yang dilaporkan di sini otomatis dicatat pada halaman Riwayat Penyiraman.

### GET `/iot/config`
Mengembalikan mode, threshold, durasi, interval, kalibrasi ADC, `config_version`.

### GET `/iot/commands`
Mengembalikan perintah pending (termasuk emergency stop/safety).

### POST `/iot/commands/{command_uid}/ack`
```json
{ "status": "executed", "pump_actual_status": true, "error_message": null }
```

### POST `/iot/status`
```json
{ "pump_actual_status": true, "active_mode": "automatic", "sensor_status": "ok", "applied_config_version": 1 }
```

## Catatan Keamanan & Failsafe
- API key perangkat disimpan sebagai hash (`password_hash`).
- Endpoint kontrol/pengaturan dashboard dilindungi Sanctum auth.
- Validasi input di backend; rate limiting dapat ditambah via middleware Laravel.
- Failsafe: durasi pompa maksimal, sensor invalid/timeout, emergency stop, command expiry, offline handling.
- **Penting**: logika keselamatan utama relay tetap harus dijalankan di firmware ESP32 (lokal), bukan hanya backend.

## Testing
```bash
cd backend
php artisan test
```

## Catatan Pengembangan
- Polling default: dashboard 5s, chart 20s (dapat diubah via frontend `.env`).
- Untuk data besar, chart rentang 7d/30d menggunakan agregasi bucket di backend.
- Export Excel mengikuti filter aktif dan mengekspor seluruh data hasil filter.