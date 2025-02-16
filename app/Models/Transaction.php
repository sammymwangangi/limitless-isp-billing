<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    protected $fillable = [
        'customer_id',
        'subscription_id',
        'type',
        'data_mb',
        'amount',
        'status',
        'metadata'
    ];

    protected $casts = [
        'data_mb' => 'integer',
        'amount' => 'decimal:2',
        'metadata' => 'array'
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }
}
