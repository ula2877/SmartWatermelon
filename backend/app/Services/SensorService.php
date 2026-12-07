<?php

namespace App\Services;

use App\Models\Device;
use App\Models\IrrigationLog;
use App\Models\PumpCommand;
use App\Models\SensorReading;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SensorService
{
    public function __construct(private IrrigationService $irrigation) {}

    public function storeReading(Device $device, array $data): SensorReading
    {
        $setting = $this->irrigation->ensureDefaults($device);
        $recordedAt = $this->normalizeRecordedAt($data['recorded_at'] ?? null);
        $pumpStatus = (bool) ($data['pump_status'] ?? false);
        $mode = $data['irrigation_mode'] ?? $setting->mode;
        $pumpReason = $data['pump_reason'] ?? null;
        $soil = (float) $data['soil_moisture'];
        $incoming = $recordedAt->format('Y-m-d H:i:s');

        return DB::transaction(function () use ($device, $data, $incoming, $recordedAt, $pumpStatus, $mode, $pumpReason, $soil) {
            // Kunci baris perangkat agar readings yang masuk hampir bersamaan
            // diproses berurutan dan tidak menghasilkan sesi ganda.
            $locked = Device::whereKey($device->id)->lockForUpdate()->firstOrFail();

            $previous = SensorReading::where('device_id', $device->id)
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->first();

            $previousRaw = $previous?->getRawOriginal('recorded_at');
            $isStale = $previousRaw !== null && $incoming < $previousRaw;

            $reading = SensorReading::create([
                'device_id' => $device->id,
                'temperature' => $data['temperature'],
                'air_humidity' => $data['air_humidity'],
                'soil_moisture' => $data['soil_moisture'],
                'soil_adc_raw' => $data['soil_adc_raw'] ?? null,
                'pump_status' => $pumpStatus,
                'irrigation_mode' => $mode,
                'pump_reason' => $pumpReason,
                'recorded_at' => $incoming,
                'created_at' => now(),
            ]);

            $locked->last_seen_at = now();
            $locked->last_ip = request()->ip();
            if (!empty($data['firmware_version'])) $locked->firmware_version = $data['firmware_version'];
            $locked->save();

            // Reading lama (replay/reconnect) tetap disimpan sebagai histori,
            // tetapi tidak boleh mengubah status atau mencatat riwayat baru.
            if (! $isStale) {
                $status = $locked->status;
                if ($status) {
                    $status->pump_actual_status = $pumpStatus;
                    $status->active_mode = $mode;
                    $status->sensor_status = 'ok';
                    $status->last_status_at = now();
                    $status->save();
                }

                // Riwayat dibuat murni dari status aktual yang dilaporkan ESP32.
                $this->irrigation->recordPumpStateFromReading(
                    $locked,
                    $pumpStatus,
                    $pumpReason,
                    $mode,
                    $soil,
                    $recordedAt->copy()->setTimezone('UTC'),
                    $previous === null,
                );
            }

            return $reading;
        });
    }

    public function latest(Device $device): ?SensorReading
    {
        return SensorReading::where('device_id', $device->id)->latest('recorded_at')->first();
    }

    public function dashboard(Device $device): array
    {
        $setting = $this->irrigation->ensureDefaults($device);
        $device->loadMissing('status');
        $latest = $this->latest($device);
        $offline = $this->irrigation->isOffline($device, $setting);
        $pendingCmd = PumpCommand::where('device_id', $device->id)
            ->whereIn('status', ['pending', 'acknowledged'])
            ->latest('requested_at')->first();
        $lastOn = IrrigationLog::where('device_id', $device->id)->latest('started_at')->first();

        return [
            'device' => [
                'id' => $device->id,
                'device_uid' => $device->device_uid,
                'name' => $device->name,
                'is_online' => !$offline,
                'last_seen_at' => $device->last_seen_at?->toIso8601String(),
                'firmware_version' => $device->firmware_version,
                'last_ip' => $device->last_ip,
                'sensor_status' => $device->status?->sensor_status ?? 'unknown',
            ],
            'latest' => $latest ? $this->readingToArray($latest) : null,
            'pump' => [
                'actual_status' => (bool) ($device->status?->pump_actual_status ?? false),
                'mode' => $setting->mode,
                'pending_command' => $pendingCmd ? [
                    'command_uid' => $pendingCmd->command_uid,
                    'command' => $pendingCmd->command,
                    'status' => $pendingCmd->status,
                    'requested_at' => $pendingCmd->requested_at?->toIso8601String(),
                ] : null,
                'last_started_at' => $lastOn?->started_at?->toIso8601String(),
                'last_duration_seconds' => $lastOn?->duration_seconds,
            ],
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
            'meta' => [
                'server_time' => now()->toIso8601String(),
                'demo_mode' => false,
            ],
        ];
    }

    public function historyQuery(Device $device, array $filters): Builder
    {
        $q = SensorReading::where('device_id', $device->id);
        $tz = 'Asia/Jakarta';
        if (!empty($filters['start_date'])) $q->where('recorded_at', '>=', Carbon::parse($filters['start_date'], $tz)->startOfDay());
        if (!empty($filters['end_date'])) $q->where('recorded_at', '<=', Carbon::parse($filters['end_date'], $tz)->endOfDay());
        if (isset($filters['pump_status']) && $filters['pump_status'] !== '') $q->where('pump_status', filter_var($filters['pump_status'], FILTER_VALIDATE_BOOLEAN));
        if (!empty($filters['irrigation_mode'])) $q->where('irrigation_mode', $filters['irrigation_mode']);

        $sortBy = in_array($filters['sort_by'] ?? '', ['recorded_at','temperature','air_humidity','soil_moisture','pump_status']) ? $filters['sort_by'] : 'recorded_at';
        $dir = strtolower($filters['sort_direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $q->orderBy($sortBy, $dir);
        return $q;
    }

    public function chart(Device $device, array $filters): array
    {
        $range = $filters['range'] ?? '24h';
        $tz = 'Asia/Jakarta';
        $end = now($tz);
        $start = match ($range) {
            '1h' => $end->copy()->subHour(),
            '6h' => $end->copy()->subHours(6),
            '24h' => $end->copy()->subDay(),
            '7d' => $end->copy()->subDays(7),
            '30d' => $end->copy()->subDays(30),
            'custom' => !empty($filters['start_date']) ? Carbon::parse($filters['start_date'], $tz)->startOfDay() : $end->copy()->subDay(),
            default => $end->copy()->subDay(),
        };
        if ($range === 'custom' && !empty($filters['end_date'])) $end = Carbon::parse($filters['end_date'], $tz)->endOfDay();

        $q = SensorReading::where('device_id', $device->id)
            ->whereBetween('recorded_at', [$start, $end])
            ->orderBy('recorded_at');

        // Aggregate for long ranges
        if (in_array($range, ['7d', '30d'])) {
            $bucket = $range === '30d' ? 360 : 60; // minutes
            $rows = $q->get();
            $grouped = $rows->groupBy(function ($r) use ($bucket) {
                $ts = Carbon::parse($r->getRawOriginal('recorded_at'), 'Asia/Jakarta')->getTimestamp();
                return (int) (floor($ts / ($bucket * 60)) * ($bucket * 60));
            });
            return $grouped->map(function ($g, $ts) {
                return [
                    'recorded_at' => Carbon::createFromTimestamp((int) $ts, 'Asia/Jakarta')->toIso8601String(),
                    'temperature' => round($g->avg('temperature'), 2),
                    'air_humidity' => round($g->avg('air_humidity'), 2),
                    'soil_moisture' => round($g->avg('soil_moisture'), 2),
                ];
            })->values()->all();
        }

        return $q->get(['recorded_at', 'temperature', 'air_humidity', 'soil_moisture', 'pump_status'])
            ->map(fn ($r) => [
                'recorded_at' => Carbon::parse($r->getRawOriginal('recorded_at'), 'Asia/Jakarta')->toIso8601String(),
                'temperature' => (float) $r->temperature,
                'air_humidity' => (float) $r->air_humidity,
                'soil_moisture' => (float) $r->soil_moisture,
                'pump_status' => (bool) $r->pump_status,
            ])->all();
    }

    public function readingToArray(SensorReading $r): array
    {
        return [
            'id' => $r->id,
            'temperature' => (float) $r->temperature,
            'air_humidity' => (float) $r->air_humidity,
            'soil_moisture' => (float) $r->soil_moisture,
            'soil_adc_raw' => $r->soil_adc_raw,
            'pump_status' => (bool) $r->pump_status,
            'irrigation_mode' => $r->irrigation_mode,
            'pump_reason' => $r->pump_reason,
            'recorded_at' => $this->formatRecordedAt($r),
        ];
    }

    private function normalizeRecordedAt(mixed $value): Carbon
    {
        $tz = 'Asia/Jakarta';
        if (!$value) return now($tz);

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->setTimezone($tz);
        }

        $str = trim((string) $value);
        // If string has explicit timezone/offset/Z, respect it then convert to WIB
        if (preg_match('/(Z|[+\-]\d{2}:?\d{2})$/', $str)) {
            return Carbon::parse($str)->setTimezone($tz);
        }

        // Naive datetime is treated as WIB wall-clock (consistent with existing DB data)
        return Carbon::parse($str, $tz)->setTimezone($tz);
    }

    private function formatRecordedAt(SensorReading $r): ?string
    {
        $raw = $r->getRawOriginal('recorded_at');
        if (!$raw) return null;
        // DB stores WIB wall-clock; emit with explicit +07:00 offset
        return Carbon::parse($raw, 'Asia/Jakarta')->toIso8601String();
    }
}
