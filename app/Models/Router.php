<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Router extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'ip_address',
        'nas_identifier',
        'type', // pppoe, hotspot, etc
        'api_port',
        'api_username',
        'api_password',
        'description',
        'location',
        'status', // active, maintenance, offline
        'last_checked_at',
    ];

    protected $casts = [
        'status' => 'string',
        'type' => 'string',
        'last_checked_at' => 'datetime',
    ];

    public function ipPools(): HasMany
    {
        return $this->hasMany(IpPool::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }
}
