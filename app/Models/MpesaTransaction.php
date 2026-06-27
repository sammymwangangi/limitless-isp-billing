<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Central-database record mapping an M-Pesa CheckoutRequestID to the tenant that
 * initiated the STK push. Pinned to the central connection so it remains readable
 * and writable regardless of whether tenancy is currently initialized.
 */
class MpesaTransaction extends Model
{
    protected $fillable = [
        'checkout_request_id',
        'merchant_request_id',
        'tenant_id',
        'shortcode',
        'amount',
        'phone',
        'status',
        'result_code',
    ];

    protected $casts = [
        'amount'      => 'decimal:2',
        'result_code' => 'integer',
    ];

    /**
     * Always resolve against the central connection, even inside a tenant context
     * where the default connection has been swapped to the tenant database.
     */
    public function getConnectionName(): ?string
    {
        return config('tenancy.database.central_connection');
    }

    public function tenant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
