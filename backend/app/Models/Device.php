<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Device extends Model
{
    use HasFactory;

    protected $fillable = [
        'device_uid', 'name', 'api_key_hash', 'firmware_version', 'last_ip', 'last_seen_at',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
    ];

    protected $hidden = ['api_key_hash'];

    public function sensorReadings(): HasMany
    {
        return $this->hasMany(SensorReading::class);
    }

    public function irrigationSetting(): HasOne
    {
        return $this->hasOne(IrrigationSetting::class);
    }

    public function pumpCommands(): HasMany
    {
        return $this->hasMany(PumpCommand::class);
    }

    public function irrigationLogs(): HasMany
    {
        return $this->hasMany(IrrigationLog::class);
    }

    public function status(): HasOne
    {
        return $this->hasOne(DeviceStatus::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }
}
