<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PumpCommand;
use App\Services\IrrigationService;
use App\Services\SensorService;
use Illuminate\Http\Request;

class IotController extends Controller
{
    public function __construct(private SensorService $sensors, private IrrigationService $irrigation) {}

    
    public function readings(Request $request)
    {
        // ESP32 boleh mengirim boolean atau string ON/OFF.
        if ($request->has('pump_status')) {
            $request->merge([
                'pump_status' => $this->normalizePumpStatus(
                    $request->input('pump_status')
                )
            ]);
        }

        $device = $request->attributes->get('device');

        $data = $request->validate([
            'device_uid' => 'nullable|string|max:100',
            'temperature' => 'required|numeric|between:-20,80',
            'air_humidity' => 'required|numeric|between:0,100',
            'soil_moisture' => 'required|numeric|between:0,100',
            'soil_adc_raw' => 'nullable|integer|min:0',
            'pump_status' => 'required|boolean',
            'irrigation_mode' => 'required|in:manual,automatic',
            'pump_reason' => 'nullable|in:manual_on,threshold_on,manual_off,threshold_off,max_duration,emergency_stop',
            'recorded_at' => 'nullable|date',
            'firmware_version' => 'nullable|string|max:50',
        ]);

        // 1. Simpan data sensor seperti sebelumnya.
        $reading = $this->sensors->storeReading($device, $data);

        // 2. Ambil pengaturan terbaru dari database.
        $setting = $this->irrigation->ensureDefaults($device);

        // 3. Ambil perintah pompa yang masih pending.
        $pumpCommand = PumpCommand::where('device_id', $device->id)
            ->whereIn('status', ['pending', 'failed'])
            ->where(function ($query) {
                $query->whereNull('expires_at')
                    ->orWhere('expires_at', '>=', now());
            })
            ->orderByRaw("CASE WHEN source = 'safety' THEN 0 ELSE 1 END")
            ->orderBy('requested_at')
            ->first([
                'command_uid',
                'command',
                'source',
                'status',
                'requested_at',
                'expires_at',
            ]);

        // 3. Kembalikan data sensor dan pengaturan kepada ESP32.
        return response()->json([
            'message' => 'Data diterima.',

            'data' => $this->sensors->readingToArray($reading),

            'pump_command' => $pumpCommand,

            'settings' => [
                'mode' => $setting->mode,
                'threshold_on' => $setting->threshold_on,
                'threshold_off' => $setting->threshold_off,
                'max_pump_duration' => $setting->max_pump_duration,
                'min_irrigation_interval' => $setting->min_irrigation_interval,
                'sensor_read_interval' => $setting->sensor_read_interval,
                'data_send_interval' => $setting->data_send_interval,
                'offline_timeout' => $setting->offline_timeout,
                'dry_adc' => $setting->dry_adc,
                'wet_adc' => $setting->wet_adc,
                'config_version' => $setting->config_version,
            ],
        ]);
    }


    public function config(Request $request)
    {
        $device = $request->attributes->get('device');
        $setting = $this->irrigation->ensureDefaults($device);
        return response()->json(['data' => [
            'mode' => $setting->mode,
            'threshold_on' => $setting->threshold_on,
            'threshold_off' => $setting->threshold_off,
            'max_pump_duration' => $setting->max_pump_duration,
            'min_irrigation_interval' => $setting->min_irrigation_interval,
            'sensor_read_interval' => $setting->sensor_read_interval,
            'data_send_interval' => $setting->data_send_interval,
            'offline_timeout' => $setting->offline_timeout,
            'dry_adc' => $setting->dry_adc,
            'wet_adc' => $setting->wet_adc,
            'config_version' => $setting->config_version,
        ]]);
    }

    public function commands(Request $request)
    {
        $device = $request->attributes->get('device');
        PumpCommand::where('device_id', $device->id)
            ->where('status', 'pending')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->update(['status' => 'expired']);

        $pending = PumpCommand::where('device_id', $device->id)
            ->where('status', 'pending')
            ->orderByRaw("CASE WHEN source='safety' THEN 0 ELSE 1 END")
            ->orderBy('requested_at')
            ->get(['command_uid', 'command', 'source', 'requested_at', 'expires_at']);

        return response()->json(['data' => $pending]);
    }

    public function ack(Request $request, string $commandUid)
    {
        $device = $request->attributes->get('device');
        $cmd = PumpCommand::where('device_id', $device->id)->where('command_uid', $commandUid)->firstOrFail();
        $data = $request->validate([
            'status' => 'required|in:acknowledged,executed,failed',
            'pump_actual_status' => 'nullable|boolean',
            'error_message' => 'nullable|string|max:500',
        ]);
        $actual = (bool) ($data['pump_actual_status'] ?? ($cmd->command === 'on'));
        $cmd = $this->irrigation->ackCommand($cmd, $data['status'], $data['error_message'] ?? null, $actual);
        return response()->json(['data' => $cmd]);
    }

    public function status(Request $request)
    {
        $device = $request->attributes->get('device');
        $data = $request->validate([
            'pump_actual_status' => 'required|boolean',
            'active_mode' => 'required|in:manual,automatic',
            'sensor_status' => 'nullable|string|max:50',
            'applied_config_version' => 'nullable|integer|min:0',
        ]);

        $device->last_seen_at = now();
        $device->last_ip = $request->ip();
        $device->save();

        $status = $device->status;
        if ($status) {
            $status->update([
                'pump_actual_status' => $data['pump_actual_status'],
                'active_mode' => $data['active_mode'],
                'sensor_status' => $data['sensor_status'] ?? $status->sensor_status,
                'applied_config_version' => $data['applied_config_version'] ?? $status->applied_config_version,
                'last_status_at' => now(),
            ]);
        }

        return response()->json(['message' => 'Status diterima.']);
    }

    /**
     * Terima boolean asli maupun string yang umum dikirim firmware ("ON"/"OFF").
     * Nilai yang tidak dikenali dibiarkan apa adanya agar validasi boolean gagal
     * dan perangkat mendapat pesan validasi yang jelas.
     */
    private function normalizePumpStatus(mixed $value): mixed
    {
        if (is_bool($value) || is_int($value)) {
            if ($value === 0 || $value === 1) return (bool) $value;
            return $value;
        }

        if (is_string($value)) {
            return match (strtolower(trim($value))) {
                'on', 'true', '1', 'high' => true,
                'off', 'false', '0', 'low' => false,
                default => $value,
            };
        }

        return $value;
    }
}
