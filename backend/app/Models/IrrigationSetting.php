<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IrrigationSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'device_id', 'mode', 'threshold_on', 'threshold_off', 'max_pump_duration',
        'min_irrigation_interval', 'sensor_read_interval', 'data_send_interval',
        'offline_timeout', 'dry_adc', 'wet_adc', 'config_version',
    ];

    protected $casts = [
        'threshold_on' => 'integer',
        'threshold_off' => 'integer',
        'max_pump_duration' => 'integer',
        'min_irrigation_interval' => 'integer',
        'sensor_read_interval' => 'integer',
        'data_send_interval' => 'integer',
        'offline_timeout' => 'integer',
        'dry_adc' => 'integer',
        'wet_adc' => 'integer',
        'config_version' => 'integer',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
