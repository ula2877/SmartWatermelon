<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Device;
use App\Models\DeviceStatus;
use App\Models\IrrigationLog;
use App\Models\IrrigationSetting;
use App\Models\PumpCommand;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class IrrigationService
{
    public function __construct(private MqttService $mqtt) {}

    public function ensureDefaults(Device $device): IrrigationSetting
    {
        $setting = $device->irrigationSetting;
        if (!$setting) {
            $setting = $device->irrigationSetting()->create([
                'mode' => 'automatic',
                'threshold_on' => 30,
                'threshold_off' => 60,
                'max_pump_duration' => 120,
                'min_irrigation_interval' => 300,
                'sensor_read_interval' => 10,
                'data_send_interval' => 10,
                'offline_timeout' => 60,
                'dry_adc' => 3500,
                'wet_adc' => 1500,
                'config_version' => 1,
            ]);
        }

        $status = $device->status;
        if (!$status) {
            $device->status()->create([
                'pump_actual_status' => false,
                'active_mode' => $setting->mode,
                'sensor_status' => 'unknown',
                'applied_config_version' => 0,
                'last_status_at' => null,
            ]);
        }

        return $setting->fresh();
    }

    public function updateSettings(Device $device, array $data, ?int $userId = null): IrrigationSetting
    {
        $setting = $this->ensureDefaults($device);
        $thresholdOn = (int) ($data['threshold_on'] ?? $setting->threshold_on);
        $thresholdOff = (int) ($data['threshold_off'] ?? $setting->threshold_off);

        if ($thresholdOn >= $thresholdOff) {
            throw ValidationException::withMessages(['threshold_on' => 'Threshold ON harus lebih kecil dari Threshold OFF.']);
        }
        foreach (['threshold_on', 'threshold_off'] as $k) {
            $v = (int) ($data[$k] ?? $setting->$k);
            if ($v < 0 || $v > 100) {
                throw ValidationException::withMessages([$k => 'Nilai kelembaban harus antara 0 sampai 100.']);
            }
        }
        if ((int) ($data['max_pump_duration'] ?? $setting->max_pump_duration) <= 0) {
            throw ValidationException::withMessages(['max_pump_duration' => 'Durasi maksimal pompa harus lebih besar dari 0.']);
        }
        if ((int) ($data['min_irrigation_interval'] ?? $setting->min_irrigation_interval) < 0) {
            throw ValidationException::withMessages(['min_irrigation_interval' => 'Jeda minimal tidak boleh negatif.']);
        }

        // Kalibrasi ADC harus valid agar firmware tidak menolak config yang
        // dikirim lewat MQTT (firmware mensyaratkan selisih minimal 50).
        $dryAdc = (int) ($data['dry_adc'] ?? $setting->dry_adc);
        $wetAdc = (int) ($data['wet_adc'] ?? $setting->wet_adc);
        if ($dryAdc < 0 || $dryAdc > 4095 || $wetAdc < 0 || $wetAdc > 4095) {
            throw ValidationException::withMessages(['dry_adc' => 'Nilai ADC kalibrasi harus antara 0 sampai 4095.']);
        }
        if (abs($dryAdc - $wetAdc) < 50) {
            throw ValidationException::withMessages(['dry_adc' => 'ADC Kering dan ADC Basah harus berbeda minimal 50.']);
        }

        $setting->fill([
            'mode' => $data['mode'] ?? $setting->mode,
            'threshold_on' => $thresholdOn,
            'threshold_off' => $thresholdOff,
            'max_pump_duration' => (int) ($data['max_pump_duration'] ?? $setting->max_pump_duration),
            'min_irrigation_interval' => (int) ($data['min_irrigation_interval'] ?? $setting->min_irrigation_interval),
            'sensor_read_interval' => (int) ($data['sensor_read_interval'] ?? $setting->sensor_read_interval),
            'data_send_interval' => (int) ($data['data_send_interval'] ?? $setting->data_send_interval),
            'offline_timeout' => (int) ($data['offline_timeout'] ?? $setting->offline_timeout),
            'dry_adc' => (int) ($data['dry_adc'] ?? $setting->dry_adc),
            'wet_adc' => (int) ($data['wet_adc'] ?? $setting->wet_adc),
            'config_version' => $setting->config_version + 1,
        ]);
        $setting->save();

        $status = $device->status;
        if ($status) {
            $status->active_mode = $setting->mode;
            $status->save();
        }

        $setting = $setting->fresh();
        $this->logActivity($device, $userId, 'settings_updated', 'Pengaturan irigasi diperbarui.', ['config_version' => $setting->config_version]);

        // DB sudah tersimpan. Jika publish gagal, request harus gagal agar UI
        // tidak menampilkan status berhasil.
        try {
            $this->mqtt->publishConfig($setting, 'settings_update');
        } catch (\Throwable $e) {
            $this->logActivity($device, $userId, 'mqtt_publish_failed', 'Gagal mengirim konfigurasi ke MQTT.', [
                'config_version' => $setting->config_version,
                'error' => $e->getMessage(),
            ]);
            throw new \App\Exceptions\MqttPublishException(
                'Pengaturan tersimpan di database, tetapi gagal dikirim ke perangkat. '.$e->getMessage()
            );
        }

        return $setting;
    }

    public function createCommand(Device $device, string $command, string $source = 'manual', ?int $userId = null): PumpCommand
    {
        $setting = $this->ensureDefaults($device);
        $device->loadMissing('status');
        $status = $device->status;

        if ($source === 'manual' && $setting->mode !== 'manual') {
            throw ValidationException::withMessages(['mode' => 'Ubah mode ke manual sebelum mengirim perintah manual.']);
        }

        if ($command === 'on' && $this->isOffline($device, $setting)) {
            throw ValidationException::withMessages(['device' => 'Perangkat offline. Perintah tidak dapat dikirim.']);
        }

        // Expire stale pending commands for same device when a new command is issued
        PumpCommand::where('device_id', $device->id)
            ->where('status', 'pending')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '<', now());
            })
            ->update(['status' => 'expired']);

        $cmd = PumpCommand::create([
            'device_id' => $device->id,
            'command_uid' => (string) Str::uuid(),
            'command' => $command,
            'status' => 'pending',
            'source' => $source,
            'requested_at' => now(),
            'expires_at' => now()->addSeconds(60),
        ]);

        $action = $command === 'on' ? 'pump_on_requested' : 'pump_off_requested';
        $desc = $command === 'on' ? 'Perintah menyalakan pompa dikirim.' : 'Perintah mematikan pompa dikirim.';
        $this->logActivity($device, $userId, $action, $desc, ['command_uid' => $cmd->command_uid, 'source' => $source]);

        try {
            $this->mqtt->publishCommand($cmd);
        } catch (\Throwable $e) {
            $cmd->status = 'failed';
            $cmd->error_message = 'Gagal publish MQTT: '.$e->getMessage();
            $cmd->save();

            $this->logActivity($device, $userId, 'mqtt_publish_failed', 'Gagal mengirim perintah pompa ke MQTT.', [
                'command_uid' => $cmd->command_uid,
                'command' => $command,
                'error' => $e->getMessage(),
            ]);
            throw new \App\Exceptions\MqttPublishException(
                'Perintah tersimpan di database, tetapi gagal dikirim ke perangkat. '.$e->getMessage()
            );
        }

        return $cmd;
    }

    public function emergencyStop(Device $device, ?int $userId = null): PumpCommand
    {
        // Emergency stop creates a safety off command and marks as high priority
        PumpCommand::where('device_id', $device->id)->where('status', 'pending')->update(['status' => 'expired', 'error_message' => 'Digantikan emergency stop']);
        $cmd = PumpCommand::create([
            'device_id' => $device->id,
            'command_uid' => (string) Str::uuid(),
            'command' => 'off',
            'status' => 'pending',
            'source' => 'safety',
            'requested_at' => now(),
            'expires_at' => now()->addSeconds(120),
        ]);
        $this->logActivity($device, $userId, 'emergency_stop', 'Emergency stop diaktifkan.', ['command_uid' => $cmd->command_uid]);

        try {
            $this->mqtt->publishCommand($cmd);
        } catch (\Throwable $e) {
            $cmd->status = 'failed';
            $cmd->error_message = 'Gagal publish MQTT: '.$e->getMessage();
            $cmd->save();

            $this->logActivity($device, $userId, 'mqtt_publish_failed', 'Gagal mengirim emergency stop ke MQTT.', [
                'command_uid' => $cmd->command_uid,
                'error' => $e->getMessage(),
            ]);
            throw new \App\Exceptions\MqttPublishException(
                'Emergency stop tersimpan di database, tetapi gagal dikirim ke perangkat. '.$e->getMessage()
            );
        }

        return $cmd;
    }

    public function ackCommand(PumpCommand $cmd, string $status, ?string $error = null, bool $actualPumpStatus = false): PumpCommand
    {
        $cmd->status = $status;
        $cmd->acknowledged_at = $cmd->acknowledged_at ?? now();
        if ($status === 'executed' || $status === 'failed') {
            $cmd->executed_at = now();
        }
        $cmd->error_message = $error;
        $cmd->save();

        $device = $cmd->device;
        $device->loadMissing('status', 'irrigationSetting');
        $st = $device->status;
        if ($st && $status === 'executed') {
            $st->pump_actual_status = $actualPumpStatus;
            $st->last_status_at = now();
            $st->save();
            // Riwayat penyiraman TIDAK dibuat di sini. Perintah/ACK hanyalah
            // niat/konfirmasi; riwayat hanya dibuat dari readings aktual ESP32.
        }

        return $cmd->fresh();
    }

    /**
     * Catat transisi status pompa berdasarkan reading aktual ESP32.
     *
     * Harus dipanggil di dalam DB transaction yang sama dengan penyimpanan
     * reading, dan baris perangkat sudah dikunci (lockForUpdate), sehingga
     * satu perangkat tidak mungkin punya lebih dari satu sesi aktif.
     *
     * @param Carbon $eventAt Waktu kejadian (recorded_at) dalam UTC.
     * @param bool $firstObservation True jika belum ada reading sebelumnya.
     */
    public function recordPumpStateFromReading(
        Device $device,
        bool $pumpOn,
        ?string $reason,
        string $mode,
        ?float $soilMoisture,
        Carbon $eventAt,
        bool $firstObservation = false,
    ): ?IrrigationLog {
        // Jangan mengarang alasan yang tidak sesuai arah perubahan status.
        // Reading yang membawa alasan "nyala" saat pompa OFF (atau sebaliknya)
        // tetap disimpan sebagai histori sensor, tetapi riwayat penyiraman
        // memakai 'unknown' agar tidak menyesatkan.
        $onReasons = ['manual_on', 'threshold_on'];
        $offReasons = ['manual_off', 'threshold_off', 'max_duration', 'emergency_stop'];
        if ($pumpOn && ($reason === null || ! in_array($reason, $onReasons, true))) {
            $reason = null;
        } elseif (! $pumpOn && $reason !== null && ! in_array($reason, $offReasons, true)) {
            $reason = null;
        }

        $active = IrrigationLog::where('device_id', $device->id)
            ->where('status', 'active')
            ->latest('started_at')
            ->lockForUpdate()
            ->first();

        if ($pumpOn) {
            if ($active) {
                // Sesi yang sama masih berjalan; jangan buat record baru.
                return $active;
            }

            return IrrigationLog::create([
                'device_id' => $device->id,
                'started_at' => $eventAt,
                'mode' => $mode === 'automatic' ? 'automatic' : 'manual',
                'start_soil_moisture' => $soilMoisture,
                // Reading pertama yang sudah ON tidak punya transisi teramati.
                'start_reason' => $reason ?: ($firstObservation ? 'recovered' : 'unknown'),
                'status' => 'active',
            ]);
        }

        if (! $active) {
            // Pompa tetap OFF: tidak ada yang perlu dicatat.
            return null;
        }

        $active->stopped_at = $eventAt;
        $active->duration_seconds = max(0, (int) ($eventAt->getTimestamp() - $active->started_at->getTimestamp()));
        $active->end_soil_moisture = $soilMoisture;
        $active->stop_reason = $reason ?: 'unknown';
        $active->status = $reason === 'emergency_stop' ? 'emergency_stopped' : 'completed';
        $active->save();

        return $active;
    }

    public function isOffline(Device $device, ?IrrigationSetting $setting = null): bool
    {
        $setting = $setting ?? $device->irrigationSetting ?? $this->ensureDefaults($device);
        if (!$device->last_seen_at) return true;
        return $device->last_seen_at->lt(now()->subSeconds($setting->offline_timeout));
    }

    public function logActivity(Device $device, ?int $userId, string $action, string $description, array $metadata = []): void
    {
        ActivityLog::create([
            'device_id' => $device->id,
            'user_id' => $userId,
            'action' => $action,
            'description' => $description,
            'metadata' => $metadata,
            'created_at' => now(),
        ]);
    }

    public function evaluateAutomatic(Device $device, float $soilMoisture): ?string
    {
        $setting = $this->ensureDefaults($device);
        $device->loadMissing('status');
        $status = $device->status;
        if (!$status || $setting->mode !== 'automatic') return null;

        $pumpOn = (bool) $status->pump_actual_status;
        $lastStop = IrrigationLog::where('device_id', $device->id)->whereNotNull('stopped_at')->latest('stopped_at')->first();
        $minIntervalOk = !$lastStop || $lastStop->stopped_at->lte(now()->subSeconds($setting->min_irrigation_interval));

        $active = IrrigationLog::where('device_id', $device->id)->where('status', 'active')->latest('started_at')->first();
        if ($pumpOn && $active && $active->started_at->lte(now()->subSeconds($setting->max_pump_duration))) {
            $status->pump_actual_status = false;
            $status->last_status_at = now();
            $status->save();
            return 'off';
        }

        if (!$pumpOn && $soilMoisture < $setting->threshold_on && $minIntervalOk) {
            $status->pump_actual_status = true;
            $status->last_status_at = now();
            $status->save();
            return 'on';
        }

        if ($pumpOn && $soilMoisture >= $setting->threshold_off) {
            $status->pump_actual_status = false;
            $status->last_status_at = now();
            $status->save();
            return 'off';
        }

        return null; // hysteresis hold
    }
}
