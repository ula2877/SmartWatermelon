<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\PumpCommand;
use App\Services\IrrigationService;
use Illuminate\Http\Request;

class PumpController extends Controller
{
    public function __construct(private IrrigationService $irrigation) {}

    public function status(Request $request)
    {
        $device = $this->device($request);
        $device->loadMissing('status', 'irrigationSetting');
        $this->irrigation->ensureDefaults($device);
        $pending = PumpCommand::where('device_id', $device->id)->latest('requested_at')->first();
        return response()->json(['data' => [
            'pump_actual_status' => (bool) ($device->status?->pump_actual_status ?? false),
            'mode' => $device->irrigationSetting?->mode,
            'is_online' => !$this->irrigation->isOffline($device),
            'last_command' => $pending ? [
                'command_uid' => $pending->command_uid,
                'command' => $pending->command,
                'status' => $pending->status,
                'requested_at' => $pending->requested_at?->toIso8601String(),
                'executed_at' => $pending->executed_at?->toIso8601String(),
                'error_message' => $pending->error_message,
            ] : null,
        ]]);
    }

    public function control(Request $request)
    {
        $data = $request->validate([
            'device_id' => 'required|integer|exists:devices,id',
            'command' => 'required|in:on,off',
        ]);
        $device = Device::findOrFail($data['device_id']);
        $cmd = $this->irrigation->createCommand($device, $data['command'], 'manual', $request->user()?->id);

        return response()->json([
            'data' => $cmd,
            'message' => 'Perintah disimpan dan akan diterima perangkat pada pengiriman data berikutnya.',
        ]);
    }

    public function emergencyStop(Request $request)
    {
        $data = $request->validate(['device_id' => 'required|integer|exists:devices,id']);
        $device = Device::findOrFail($data['device_id']);
        $cmd = $this->irrigation->emergencyStop($device, $request->user()?->id);
        return response()->json([
            'data' => $cmd,
            'message' => 'Emergency stop disimpan dan akan diterima perangkat pada pengiriman data berikutnya.',
        ]);
    }

    private function device(Request $request): Device
    {
        $id = $request->query('device_id');
        if ($id) return Device::findOrFail($id);
        $d = Device::first();
        abort_if(!$d, 404, 'Belum ada perangkat terdaftar.');
        return $d;
    }
}
