<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Services\SensorService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __construct(private SensorService $sensors) {}

    public function index(Request $request)
    {
        $device = $this->resolveDevice($request);
        if (!$device) {
            return response()->json(['data' => [
                'device' => null,
                'latest' => null,
                'pump' => ['actual_status' => false, 'mode' => 'automatic', 'pending_command' => null, 'last_started_at' => null, 'last_duration_seconds' => null],
                'settings' => null,
                'meta' => ['server_time' => now()->toIso8601String(), 'demo_mode' => false],
            ]]);
        }
        return response()->json(['data' => $this->sensors->dashboard($device)]);
    }

    private function resolveDevice(Request $request): ?Device
    {
        $id = $request->query('device_id');
        if ($id) return Device::findOrFail($id);
        return Device::query()->first();
    }
}
