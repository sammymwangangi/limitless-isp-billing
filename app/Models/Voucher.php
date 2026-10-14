<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Voucher extends Model
{
    protected $fillable = [
        'code',
        'package_id',
        'batch',
        'price',
        'validity_days',
        'data_cap_mb',
        'status',
        'used_by',
        'used_at',
        'expires_at',
    ];

    protected $casts = [
        'price'         => 'decimal:2',
        'validity_days' => 'integer',
        'data_cap_mb'   => 'integer',
        'used_at'       => 'datetime',
        'expires_at'    => 'datetime',
    ];

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public function isRedeemable(): bool
    {
        return $this->status === 'unused'
            && (! $this->expires_at || $this->expires_at->isFuture());
    }
}
