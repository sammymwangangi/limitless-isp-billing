<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IpAddress extends Model
{
    use HasFactory;

    protected $fillable = [
        'ip_pool_id',
        'device_id',
        'address',
        'type', // static, dynamic
        'status', // assigned, available, reserved
        'lease_start',
        'lease_end',
    ];

    protected $casts = [
        'status' => 'string',
        'type' => 'string',
        'lease_start' => 'datetime',
        'lease_end' => 'datetime',
    ];

    public function ipPool(): BelongsTo
    {
        return $this->belongsTo(IpPool::class);
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
