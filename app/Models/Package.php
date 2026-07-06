<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Package extends Model
{
    use HasFactory;
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontLogIfAttributesChangedOnly(['updated_at']);
    }

    protected $fillable = [
        'name',
        'description',
        'price',
        'download_speed',
        'upload_speed',
        'data_cap',
        'throttle_speed',
        'burst_enabled',
        'priority',
        'is_active',
        'speed_mbps',
        'bandwidth_limit',
        'validity_days',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'download_speed' => 'integer',
        'upload_speed' => 'integer',
        'data_cap' => 'integer',
        'throttle_speed' => 'integer',
        'burst_enabled' => 'boolean',
        'priority' => 'integer',
        'is_active' => 'boolean',
        'speed_mbps' => 'integer',
        'bandwidth_limit' => 'integer',
        'validity_days' => 'integer',
    ];

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
