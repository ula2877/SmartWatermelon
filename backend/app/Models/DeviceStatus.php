<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceStatus extends Model
{
    use HasFactory;

    protected $table = 'device_status';

    protected $fillable = [
        'device_id', 'pump_actual_status', 'active_mode', 'sensor_status',
        'applied_config_version', 'last_status_at',
    ];

    protected $casts = [
        'pump_actual_status' => 'boolean',
        'applied_config_version' => 'integer',
        'last_status_at' => 'datetime',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
