<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SensorReading extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'device_id', 'temperature', 'air_humidity', 'soil_moisture', 'soil_adc_raw',
        'pump_status', 'irrigation_mode', 'pump_reason', 'recorded_at', 'created_at',
    ];

    protected $casts = [
        'temperature' => 'decimal:2',
        'air_humidity' => 'decimal:2',
        'soil_moisture' => 'decimal:2',
        'soil_adc_raw' => 'integer',
        'pump_status' => 'boolean',
        'recorded_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
