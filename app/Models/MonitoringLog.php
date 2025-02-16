<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonitoringLog extends Model
{
    protected $fillable = [
        'device_id',
        'rx_rate',
        'tx_rate',
        'signal_strength',
        'ccq',
        'noise_floor',
        'tx_rate_limit',
        'rx_rate_limit',
        'interface_details',
    ];

    protected $casts = [
        'rx_rate' => 'integer',
        'tx_rate' => 'integer',
        'signal_strength' => 'integer',
        'ccq' => 'integer',
        'noise_floor' => 'integer',
        'interface_details' => 'array',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
