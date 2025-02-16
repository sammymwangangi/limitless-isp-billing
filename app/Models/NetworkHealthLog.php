<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NetworkHealthLog extends Model
{
    protected $fillable = [
        'device_id',
        'metrics',
        'alerts',
    ];

    protected $casts = [
        'metrics' => 'array',
        'alerts' => 'array',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
