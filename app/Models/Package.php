<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Package extends Model
{
    use HasFactory;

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
    ];

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }
}
