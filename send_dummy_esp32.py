import random
import time
from datetime import datetime, timezone, timedelta

import requests

# ====== KONFIGURASI ======
BASE_URL = "http://localhost:8000/api/v1/iot/readings"
API_KEY = "smart-irrigation-device-key"  # ganti dengan API key perangkat Anda
DEVICE_UID = "ESP32-001"
INTERVAL_SECONDS = 5
# ========================

HEADERS = {
    "Content-Type": "application/json",
    "Accept": "application/json",
    "X-API-KEY": API_KEY,
    "X-Device-Uid": DEVICE_UID,
}


def clamp(value: float, min_value: float, max_value: float) -> float:
    return max(min_value, min(max_value, value))


def main() -> None:
    temperature = 29.0
    air_humidity = 75.0
    soil_moisture = 45.0
    pump_status = False

    print(f"Mengirim data dummy ke {BASE_URL} setiap {INTERVAL_SECONDS} detik...")
    print("Tekan Ctrl+C untuk berhenti.\n")

    while True:
        try:
            # Simulasi perubahan nilai sensor secara realistis
            temperature = clamp(temperature + random.uniform(-0.5, 0.5), 24.0, 36.0)
            air_humidity = clamp(air_humidity + random.uniform(-1.5, 1.5), 45.0, 95.0)

            # Tanah mengering perlahan saat pompa OFF, membasah saat ON
            soil_delta = random.uniform(0.5, 1.2) if pump_status else random.uniform(-0.8, -0.2)
            soil_moisture = clamp(soil_moisture + soil_delta, 15.0, 85.0)

            # Logika pompa sederhana (hysteresis)
            previous_pump_status = pump_status
            if not pump_status and soil_moisture < 30:
                pump_status = True
            elif pump_status and soil_moisture >= 60:
                pump_status = False

            # pump_reason hanya dikirim saat status pompa benar-benar berubah.
            pump_reason = None
            if not previous_pump_status and pump_status:
                pump_reason = "threshold_on"
            elif previous_pump_status and not pump_status:
                pump_reason = "threshold_off"

            soil_adc_raw = int(3500 - (soil_moisture / 100) * 2000)

            # Waktu lokal WIB (+07:00)
            tz_wib = timezone(timedelta(hours=7))
            recorded_at = datetime.now(tz_wib).isoformat(timespec="seconds")

            payload = {
                "device_uid": DEVICE_UID,
                "temperature": round(temperature, 2),
                "air_humidity": round(air_humidity, 2),
                "soil_moisture": round(soil_moisture, 2),
                "soil_adc_raw": soil_adc_raw,
                "pump_status": "ON" if pump_status else "OFF",
                "irrigation_mode": "automatic",
                "recorded_at": recorded_at,
            }
            if pump_reason:
                payload["pump_reason"] = pump_reason

            response = requests.post(BASE_URL, json=payload, headers=HEADERS, timeout=10)
            timestamp = datetime.now().strftime("%Y-%m-%d %H:%M:%S")

            if response.ok:
                print(
                    f"[{timestamp}] OK {response.status_code} | "
                    f"Suhu={payload['temperature']}°C, "
                    f"Udara={payload['air_humidity']}%, "
                    f"Tanah={payload['soil_moisture']}%, "
                    f"Pompa={'ON' if pump_status else 'OFF'}"
                )
            else:
                print(f"[{timestamp}] ERROR {response.status_code}: {response.text}")

        except requests.RequestException as e:
            timestamp = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
            print(f"[{timestamp}] Gagal kirim data: {e}")
        except KeyboardInterrupt:
            print("\nDihentikan oleh pengguna.")
            break

        time.sleep(INTERVAL_SECONDS)


if __name__ == "__main__":
    main()
