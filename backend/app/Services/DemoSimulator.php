<?php

namespace App\Services;

use App\Models\Device;
use App\Models\SensorReading;
use Illuminate\Support\Carbon;

class DemoSimulator
{
    public function __construct(private SensorService $sensors, private IrrigationService $irrigation) {}

    public function ensureDemoDevice(): Device
    {
        $uid = config('app.demo_device_uid', 'ESP32-001');
        $device = Device::where('device_uid', $uid)->first();
        if (!$device) {
            $device = Device::create([
                'device_uid' => $uid,
                'name' => config('app.demo_device_name', 'ESP32 Simulasi'),
                'api_key_hash' => password_hash(config('app.demo_device_api_key', 'demo-device-key'), PASSWORD_BCRYPT),
                'firmware_version' => 'sim-1.0.0',
                'last_seen_at' => now(),
                'last_ip' => '127.0.0.1',
            ]);
        }
        $this->irrigation->ensureDefaults($device);
        return $device;
    }

    public function tick(Device $device): SensorReading
    {
        $device->loadMissing('status', 'irrigationSetting');
        $setting = $this->irrigation->ensureDefaults($device);
        $last = SensorReading::where('device_id', $device->id)->latest('recorded_at')->first();

        $temp = $last ? (float) $last->temperature : 28.5;
        $hum = $last ? (float) $last->air_humidity : 72.0;
        $soil = $last ? (float) $last->soil_moisture : 45.0;
        $pumpOn = (bool) ($device->status?->pump_actual_status ?? false);

        $temp = $this->clamp($temp + (rand(-15, 15) / 10), 24, 36);
        $hum = $this->clamp($hum + (rand(-20, 20) / 10), 45, 95);
        $soilDelta = $pumpOn ? rand(8, 20) / 10 : -(rand(2, 10) / 10);
        $soil = $this->clamp($soil + $soilDelta, 15, 85);

        // Apply auto logic in demo
        if ($setting->mode === 'automatic') {
            $action = $this->irrigation->evaluateAutomatic($device, $soil);
            $device->refresh()->load('status');
            $pumpOn = (bool) ($device->status?->pump_actual_status ?? $pumpOn);
        } else {
            $pumpOn = (bool) ($device->status?->pump_actual_status ?? false);
        }

        $reading = $this->sensors->storeReading($device, [
            'temperature' => round($temp, 2),
            'air_humidity' => round($hum, 2),
            'soil_moisture' => round($soil, 2),
            'soil_adc_raw' => (int) round(3500 - ($soil / 100) * 2000),
            'pump_status' => $pumpOn,
            'irrigation_mode' => $setting->mode,
            'recorded_at' => now()->toIso8601String(),
        ]);

        $device->last_seen_at = now();
        $device->save();

        return $reading;
    }

    public function seedHistory(Device $device, int $points = 120): void
    {
        if (SensorReading::where('device_id', $device->id)->exists()) return;
        $now = now();
        $temp = 28.5; $hum = 72; $soil = 50; $pump = false;
        for ($i = $points; $i >= 0; $i--) {
            $ts = $now->copy()->subMinutes($i * 5);
            $temp = $this->clamp($temp + (rand(-10, 10) / 10), 24, 36);
            $hum = $this->clamp($hum + (rand(-15, 15) / 10), 45, 95);
            $soil = $this->clamp($soil + ($pump ? 0.8 : -0.3) + (rand(-5, 5) / 10), 15, 85);
            if (!$pump && $soil < 30) $pump = true;
            if ($pump && $soil >= 60) $pump = false;
            SensorReading::create([
                'device_id' => $device->id,
                'temperature' => round($temp, 2),
                'air_humidity' => round($hum, 2),
                'soil_moisture' => round($soil, 2),
                'soil_adc_raw' => (int) round(3500 - ($soil / 100) * 2000),
                'pump_status' => $pump,
                'irrigation_mode' => 'automatic',
                'recorded_at' => $ts,
                'created_at' => $ts,
            ]);
        }
        $device->last_seen_at = now();
        $device->save();
        $st = $device->status;
        if ($st) { $st->pump_actual_status = $pump; $st->sensor_status = 'ok'; $st->last_status_at = now(); $st->save(); }
    }

    private function clamp(float $v, float $min, float $max): float
    {
        return max($min, min($max, $v));
    }
}
