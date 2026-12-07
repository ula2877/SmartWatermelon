<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PumpCommand extends Model
{
    use HasFactory;

    protected $fillable = [
        'device_id', 'command_uid', 'command', 'status', 'source',
        'requested_at', 'acknowledged_at', 'executed_at', 'expires_at', 'error_message',
    ];

    protected $casts = [
        'requested_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'executed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
