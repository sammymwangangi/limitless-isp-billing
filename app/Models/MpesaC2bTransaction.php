<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Central-database ledger of C2B (paybill) confirmations. Pinned to the central
 * connection so it is writable whether or not tenancy is initialized.
 */
class MpesaC2bTransaction extends Model
{
    protected $fillable = [
        'trans_id',
        'tenant_id',
        'shortcode',
        'bill_ref',
        'msisdn',
        'amount',
        'matched',
        'payment_id',
        'raw',
    ];

    protected $casts = [
        'amount'  => 'decimal:2',
        'matched' => 'boolean',
        'raw'     => 'array',
    ];

    public function getConnectionName(): ?string
    {
        return config('tenancy.database.central_connection');
    }
}
