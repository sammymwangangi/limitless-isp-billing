<?php

namespace App\Providers;

use App\Events\SubscriptionActivated;
use App\Listeners\HandleSubscriptionActivation;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        SubscriptionActivated::class => [
            HandleSubscriptionActivation::class,
        ],
    ];

    public function boot()
    {
        //
    }
}
