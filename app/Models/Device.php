<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Device extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'router_id',
        'mac_address',
        'ip_address',
        'hostname',
        'type', // router, switch, access-point, cpe
        'model',
        'auth_type', // pppoe, hotspot
        'username',
        'password',
        'status', // active, suspended, blacklisted
        'last_seen',
    ];

    protected $casts = [
        'status' => 'string',
        'type' => 'string',
        'auth_type' => 'string',
        'last_seen' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(Router::class);
    }

    public function networkHealthLogs(): HasMany
    {
        return $this->hasMany(NetworkHealthLog::class);
    }

    public function latestHealthLog(): HasOne
    {
        return $this->hasOne(NetworkHealthLog::class)->latestOfMany();
    }

    public function monitoringLogs(): HasMany
    {
        return $this->hasMany(MonitoringLog::class);
    }

    public function latestMonitoringLog(): HasOne
    {
        return $this->hasOne(MonitoringLog::class)->latestOfMany();
    }
}
