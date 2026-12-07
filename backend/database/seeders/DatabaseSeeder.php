<?php

namespace Database\Seeders;

use App\Models\Device;
use App\Models\User;
use App\Services\IrrigationService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@smart-irrigation.local'],
            ['name' => 'Admin', 'password' => Hash::make('password123')]
        );

        $device = Device::query()->updateOrCreate(
            ['device_uid' => env('DEFAULT_DEVICE_UID', 'ESP32-001')],
            [
                'name' => env('DEFAULT_DEVICE_NAME', 'ESP32 Kebun 1'),
                'api_key_hash' => password_hash(env('DEFAULT_DEVICE_API_KEY', 'smart-irrigation-device-key'), PASSWORD_BCRYPT),
                'firmware_version' => '1.0.0',
                'last_seen_at' => null,
                'last_ip' => null,
            ]
        );

        app(IrrigationService::class)->ensureDefaults($device);
    }
}
