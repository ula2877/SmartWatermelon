<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Services\IrrigationService;

class DeviceController extends Controller
{
    public function __construct(private IrrigationService $irrigation) {}

    public function index()
    {
        $devices = Device::with(['status', 'irrigationSetting'])->get()->map(function ($d) {
            $this->irrigation->ensureDefaults($d);
            $d->load(['status', 'irrigationSetting']);
            return $this->transform($d);
        });
        return response()->json(['data' => $devices]);
    }

    public function show($id)
    {
        $d = Device::with(['status', 'irrigationSetting'])->findOrFail($id);
        $this->irrigation->ensureDefaults($d);
        $d->load(['status', 'irrigationSetting']);
        return response()->json(['data' => $this->transform($d)]);
    }

    private function transform(Device $d): array
    {
        $offline = $this->irrigation->isOffline($d);
        $st = $d->status;
        $set = $d->irrigationSetting;
        $configSynced = $st && $set && $st->applied_config_version === $set->config_version;
        return [
            'id' => $d->id,
            'device_uid' => $d->device_uid,
            'name' => $d->name,
            'firmware_version' => $d->firmware_version,
            'last_ip' => $d->last_ip,
            'last_seen_at' => $d->last_seen_at?->toIso8601String(),
            'is_online' => !$offline,
            'sensor_status' => $st?->sensor_status ?? 'unknown',
            'pump_actual_status' => (bool) ($st?->pump_actual_status ?? false),
            'active_mode' => $st?->active_mode ?? $set?->mode,
            'applied_config_version' => $st?->applied_config_version,
            'config_version' => $set?->config_version,
            'config_synced' => $configSynced,
        ];
    }
}
