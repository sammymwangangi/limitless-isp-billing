<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'description',
        'price_monthly',
        'setup_fee',
        'price_unit',
        'max_subscribers',
        'trial_days',
        'is_active',
        'features',
    ];

    protected $casts = [
        'price_monthly'   => 'decimal:2',
        'setup_fee'       => 'decimal:2',
        'max_subscribers' => 'integer',
        'trial_days'      => 'integer',
        'is_active'       => 'boolean',
        'features'        => 'array',
    ];

    public function getPriceLabel(): string
    {
        return match ($this->price_unit) {
            'flat'            => 'KES ' . number_format($this->price_monthly) . '/mo',
            'per_subscriber'  => '$0.25/subscriber/mo',
            'revenue_share'   => '3% of revenue',
            'negotiated'      => 'Contact us',
            default           => '—',
        };
    }
}
