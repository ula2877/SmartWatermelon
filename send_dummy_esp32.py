
import random
import time
from datetime import datetime, timezone, timedelta

import requests

# ====== KONFIGURASI ======
BASE_URL = "http://localhost:8000/api/v1/iot/readings"
ACK_URL = "http://localhost:8000/api/v1/iot/commands/{command_uid}/ack"

# BASE_URL = "https://api.smartwatermelon.my.id/api/v1/iot/readings"
# ACK_URL = "https://api.smartwatermelon.my.id/api/v1/iot/commands/{command_uid}/ack"

API_KEY = "smart-irrigation-device-key"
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


def print_settings(settings: dict) -> None:
    print("\n========== SETTING DARI SERVER ==========")

    setting_labels = {
        "mode": "Mode Irigasi",
        "threshold_on": "Ambang Pompa ON",
        "threshold_off": "Ambang Pompa OFF",
        "max_pump_duration": "Durasi Maksimal Pompa",
        "min_irrigation_interval": "Interval Minimum Irigasi",
        "sensor_read_interval": "Interval Baca Sensor",
        "data_send_interval": "Interval Kirim Data",
        "offline_timeout": "Offline Timeout",
        "dry_adc": "ADC Tanah Kering",
        "wet_adc": "ADC Tanah Basah",
        "config_version": "Config Version",
    }

    for key, label in setting_labels.items():
        if key in settings:
            print(f"{label:<28}: {settings[key]}")

    print("=========================================\n")


def acknowledge_command(command_uid: str, status: str, error_message=None):
    """Mengirim status command ke Laravel."""

    url = ACK_URL.format(command_uid=command_uid)

    payload = {
        "status": status,
    }

    if error_message:
        payload["error_message"] = error_message

    try:
        response = requests.post(
            url,
            json=payload,
            headers=HEADERS,
            timeout=10,
        )

        if response.ok:
            print(f"[ACK] {command_uid} -> {status}")
        else:
            print(
                f"[ACK ERROR] {response.status_code}: "
                f"{response.text}"
            )

    except requests.RequestException as e:
        print(f"[ACK ERROR] Gagal mengirim ACK: {e}")


def process_pump_command(command_data: dict, current_status: bool) -> bool:
    """
    Membaca pump_command dari response Laravel.
    Mengembalikan status pompa terbaru.
    """

    if not isinstance(command_data, dict):
        return current_status

    command_uid = command_data.get("command_uid")
    command = str(command_data.get("command", "")).lower()
    source = command_data.get("source", "manual")

    # Backend menyimpan emergency stop sebagai command "off" + source "safety".
    if source == "safety":
        command = "emergency_stop"

    if not command_uid:
        print("[COMMAND] command_uid tidak ditemukan.")
        return current_status

    if command not in ("on", "off", "emergency_stop"):
        print(f"[COMMAND] Perintah tidak dikenal: {command}")
        acknowledge_command(
            command_uid,
            "failed",
            "Perintah tidak dikenal",
        )
        return current_status

    print("\n========== PUMP COMMAND ==========")
    print(f"Command UID : {command_uid}")
    print(f"Command     : {command.upper()}")
    print(f"Source      : {source}")

    # Konfirmasi bahwa perangkat sudah menerima command.
    acknowledge_command(command_uid, "acknowledged")

    try:
        if command == "on":
            current_status = True
        elif command in ("off", "emergency_stop"):
            current_status = False

        print(f"[PUMP] Pompa berhasil diubah menjadi {'ON' if current_status else 'OFF'}")

        # Simulasi eksekusi berhasil.
        acknowledge_command(command_uid, "executed")

    except Exception as e:
        acknowledge_command(
            command_uid,
            "failed",
            str(e),
        )

    print("==================================\n")

    return current_status


def main() -> None:
    temperature = 29.0
    air_humidity = 75.0
    soil_moisture = 45.0
    pump_status = False

    tz_wib = timezone(timedelta(hours=7))

    print(f"Mengirim data dummy ke {BASE_URL} setiap {INTERVAL_SECONDS} detik...")
    print("Menunggu pump_command dari server...")
    print("Tekan Ctrl+C untuk berhenti.\n")

    while True:
        try:
            # Simulasi perubahan sensor
            temperature = clamp(
                temperature + random.uniform(-0.5, 0.5),
                24.0,
                36.0,
            )

            air_humidity = clamp(
                air_humidity + random.uniform(-1.5, 1.5),
                45.0,
                95.0,
            )

            # Tanah mengering saat pompa OFF dan membasah saat ON
            soil_delta = (
                random.uniform(0.5, 1.2)
                if pump_status
                else random.uniform(-0.8, -0.2)
            )

            soil_moisture = clamp(
                soil_moisture + soil_delta,
                15.0,
                85.0,
            )

            # Logika otomatis sebagai simulasi lokal.
            # Command dari server akan diproses setelah response diterima.
            if pump_status is False and soil_moisture < 30:
                pump_status = True
            elif pump_status is True and soil_moisture >= 60:
                pump_status = False

            soil_adc_raw = int(
                3500 - (soil_moisture / 100) * 2000
            )

            recorded_at = datetime.now(tz_wib).isoformat(
                timespec="seconds"
            )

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

            response = requests.post(
                BASE_URL,
                json=payload,
                headers=HEADERS,
                timeout=10,
            )

            timestamp = datetime.now().strftime("%Y-%m-%d %H:%M:%S")

            if response.ok:
                result = response.json()

                # Ambil command dari server.
                pump_command = result.get("pump_command")

                if pump_command:
                    pump_status = process_pump_command(
                        pump_command,
                        pump_status,
                    )

                print(
                    f"\n[{timestamp}] OK {response.status_code} | "
                    f"Suhu={payload['temperature']}°C | "
                    f"Udara={payload['air_humidity']}% | "
                    f"Tanah={payload['soil_moisture']}% | "
                    f"ADC={soil_adc_raw} | "
                    f"Pompa={'ON' if pump_status else 'OFF'}"
                )

                print(pump_command)

                settings = result.get("settings")

                if isinstance(settings, dict):
                    print_settings(settings)
                else:
                    print(
                        "PERINGATAN: Response API tidak memiliki data settings."
                    )

            else:
                print(
                    f"\n[{timestamp}] ERROR "
                    f"{response.status_code}: {response.text}"
                )

        except requests.RequestException as e:
            timestamp = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
            print(f"\n[{timestamp}] Gagal kirim data: {e}")

        except (ValueError, TypeError) as e:
            print(f"Response API tidak valid: {e}")

        except KeyboardInterrupt:
            print("\nDihentikan oleh pengguna.")
            break

        time.sleep(INTERVAL_SECONDS)


if __name__ == "__main__":
    main()
