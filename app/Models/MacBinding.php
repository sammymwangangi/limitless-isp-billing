<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MacBinding extends Model
{
    protected $fillable = [
        'mac_address',
        'customer_id',
        'package_id',
        'description',
        'status',
        'last_seen',
    ];

    protected $casts = [
        'last_seen' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    /** Normalise a MAC to upper-case colon-separated form (AA:BB:CC:DD:EE:FF). */
    public static function normalizeMac(string $mac): string
    {
        $hex = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', $mac));

        return implode(':', str_split($hex, 2));
    }
}
