<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IpPool extends Model
{
    use HasFactory;

    protected $fillable = [
        'router_id',
        'name',
        'network',
        'netmask',
        'gateway',
        'range_start',
        'range_end',
        'type', // static, dynamic
        'description',
        'status', // active, full, inactive
    ];

    protected $casts = [
        'status' => 'string',
        'type' => 'string',
    ];

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function ipAddresses(): HasMany
    {
        return $this->hasMany(IpAddress::class);
    }
}
