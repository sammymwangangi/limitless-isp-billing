<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A charge the PLATFORM raises against a tenant (ISP): a one-off setup fee or a
 * monthly subscription. Central-connection so it is readable/writable regardless
 * of tenant context.
 */
class TenantInvoice extends Model
{
    protected $fillable = [
        'tenant_id',
        'plan_slug',
        'type',
        'description',
        'amount',
        'period_start',
        'period_end',
        'due_date',
        'status',
        'paid_at',
        'payment_method',
        'payment_reference',
    ];

    protected $casts = [
        'amount'       => 'decimal:2',
        'period_start' => 'date',
        'period_end'   => 'date',
        'due_date'     => 'date',
        'paid_at'      => 'datetime',
    ];

    public function getConnectionName(): ?string
    {
        return config('tenancy.database.central_connection');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }
}
