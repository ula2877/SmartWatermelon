<?php

namespace App\Http\Middleware;

use App\Models\Device;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $apiKey = $request->header('X-API-KEY') ?? $request->header('X-Device-Key');
        $deviceUid = $request->header('X-Device-Uid') ?? $request->input('device_uid');

        if (!$apiKey) {
            return response()->json(['message' => 'API Key perangkat tidak ditemukan.'], 401);
        }

        $device = null;
        if ($deviceUid) {
            $device = Device::where('device_uid', $deviceUid)->first();
        } else {
            // Fallback: identify by API key (small device count expected)
            foreach (Device::all() as $d) {
                if (password_verify($apiKey, $d->api_key_hash)) { $device = $d; break; }
            }
        }

        if (!$device || !password_verify($apiKey, $device->api_key_hash)) {
            return response()->json(['message' => 'API Key perangkat tidak valid atau perangkat tidak terdaftar.'], 401);
        }

        $request->attributes->set('device', $device);
        return $next($request);
    }
}
