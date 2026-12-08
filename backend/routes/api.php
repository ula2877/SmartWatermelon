<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\IotController;
use App\Http\Controllers\Api\IrrigationLogController;
use App\Http\Controllers\Api\PumpController;
use App\Http\Controllers\Api\SensorController;
use App\Http\Controllers\Api\SettingsController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        // 1. Check database
        $db = [
            'status' => 'ok',
            'database' => null,
        ];

        try {
            \Illuminate\Support\Facades\DB::connection()->getPdo();

            $db['database'] = \Illuminate\Support\Facades\DB::connection()
                ->getDatabaseName();

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error(
                'Health Check Database Failed',
                ['error' => $e->getMessage()]
            );

            $db = [
                'status' => 'error',
                'message' => 'Database connection failed.',
            ];
        }

        // 2. Backend status
        // Jika endpoint berhasil dijalankan, Laravel dapat merespons.
        $backend = 'ok';

        // 3. Determine overall status
        $ok = ($backend === 'ok' && $db['status'] === 'ok');

        return response()->json([
            'status' => $ok ? 'ok' : 'degraded',

            'backend' => $backend,

            'database' => $db,

            'timestamp' => now('Asia/Jakarta')->toIso8601String(),

        ], $ok ? 200 : 503);
    });

    Route::post('/auth/login', [AuthController::class, 'login']);

    // Public read endpoints for dashboard (can be protected later; auth optional for demo)
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/sensors/latest', [SensorController::class, 'latest']);
    Route::get('/sensors/history', [SensorController::class, 'history']);
    Route::get('/sensors/chart', [SensorController::class, 'chart']);
    Route::get('/sensors/export', [SensorController::class, 'export']);
    Route::get('/pump/status', [PumpController::class, 'status']);
    Route::get('/irrigation/settings', [SettingsController::class, 'show']);
    Route::get('/irrigation/logs', [IrrigationLogController::class, 'index']);
    Route::get('/irrigation/export', [IrrigationLogController::class, 'export']);
    Route::get('/devices', [DeviceController::class, 'index']);
    Route::get('/devices/{id}', [DeviceController::class, 'show']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::put('/auth/profile', [AuthController::class, 'updateProfile']);
        Route::put('/auth/password', [AuthController::class, 'updatePassword']);
        Route::post('/pump/control', [PumpController::class, 'control']);
        Route::post('/pump/emergency-stop', [PumpController::class, 'emergencyStop']);
        Route::put('/irrigation/settings', [SettingsController::class, 'update']);

        // Hapus data historis berdasarkan rentang waktu (khusus user terautentikasi).
        Route::get('/sensors/history/delete-preview', [SensorController::class, 'deletePreview']);
        Route::delete('/sensors/history', [SensorController::class, 'destroy']);
        Route::get('/irrigation/logs/delete-preview', [IrrigationLogController::class, 'deletePreview']);
        Route::delete('/irrigation/logs', [IrrigationLogController::class, 'destroy']);
    });

    Route::middleware('device.auth')->prefix('iot')->group(function () {
        Route::post('/readings', [IotController::class, 'readings']);
        Route::get('/config', [IotController::class, 'config']);
        Route::get('/commands', [IotController::class, 'commands']);
        Route::post('/commands/{command_uid}/ack', [IotController::class, 'ack']);
        Route::post('/status', [IotController::class, 'status']);
    });
});
