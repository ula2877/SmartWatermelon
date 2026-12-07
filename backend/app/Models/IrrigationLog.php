<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IrrigationLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'device_id', 'started_at', 'stopped_at', 'duration_seconds', 'mode',
        'start_soil_moisture', 'end_soil_moisture', 'start_reason', 'stop_reason', 'status',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'stopped_at' => 'datetime',
        'duration_seconds' => 'integer',
        'start_soil_moisture' => 'decimal:2',
        'end_soil_moisture' => 'decimal:2',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
