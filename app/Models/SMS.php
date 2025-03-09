<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SMS extends Model
{
    use HasFactory;

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($sms) {
            // For bulk messages, set a placeholder recipient
            if ($sms->type === 'bulk' && empty($sms->recipient)) {
                $sms->recipient = 'bulk';
            }
        });
    }

    protected $table = 'sms';

    protected $fillable = [
        'customer_id',
        'message',
        'recipient',
        'status', // sent, failed, pending
        'type', // payment_reminder, disconnection_notice, payment_confirmation, bulk, custom
        'message_id',
        'delivery_status',
        'sent_at',
        'error_message',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'status' => 'string',
        'type' => 'string',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
