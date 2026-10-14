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
        'connection_verified_at',
        'last_radius_seen_at',
    ];

    protected $casts = [
        'api_password' => 'encrypted',
        'connection_verified_at' => 'datetime',
        'last_radius_seen_at' => 'datetime',
        'status' => 'string',
        'type' => 'string',
        'last_checked_at' => 'datetime',
    ];

    protected $hidden = ['api_password'];

    protected static function booted(): void
    {
        static::creating(function (Router $router) {
            $router->onboarding_id = (string) \Illuminate\Support\Str::uuid();
        });
    }

    public function ipPools(): HasMany
    {
        return $this->hasMany(IpPool::class);
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }
}
