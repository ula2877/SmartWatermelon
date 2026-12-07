<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Services\IrrigationService;
use App\Services\MqttService;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function __construct(private IrrigationService $irrigation, private MqttService $mqtt) {}

    public function show(Request $request)
    {
        $device = $this->device($request);
        $setting = $this->irrigation->ensureDefaults($device);
        return response()->json(['data' => $setting]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'device_id' => 'required|integer|exists:devices,id',
            'mode' => 'required|in:manual,automatic',
            'threshold_on' => 'required|integer|min:0|max:100',
            'threshold_off' => 'required|integer|min:0|max:100',
            'max_pump_duration' => 'required|integer|min:1',
            'min_irrigation_interval' => 'required|integer|min:0',
            'sensor_read_interval' => 'nullable|integer|min:1',
            'data_send_interval' => 'nullable|integer|min:1',
            'offline_timeout' => 'nullable|integer|min:10',
            'dry_adc' => 'nullable|integer|min:0|max:4095',
            'wet_adc' => 'nullable|integer|min:0|max:4095',
        ]);

        $device = Device::findOrFail($data['device_id']);
        $setting = $this->irrigation->updateSettings($device, $data, $request->user()?->id);

        return response()->json([
            'data' => $setting,
            'mqtt' => [
                'published' => true,
                'topic' => $this->mqtt->topic('config'),
                'qos' => 1,
                'retain' => true,
            ],
            'message' => 'Pengaturan berhasil disimpan dan dikirim ke perangkat.',
        ]);
    }

    private function device(Request $request): Device
    {
        $id = $request->query('device_id') ?? $request->input('device_id');
        if ($id) return Device::findOrFail($id);
        $d = Device::first();
        abort_if(!$d, 404, 'Belum ada perangkat terdaftar.');
        return $d;
    }
}
