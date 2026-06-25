<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Models\User;
use App\Observers\UserObserver;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        User::observe(UserObserver::class);

        // Register custom SMS notification channel
        \Illuminate\Support\Facades\Notification::extend('custom-sms', function ($app) {
            return new \App\Notifications\Channels\SmsChannel(
                $app->make(\App\Services\SmsService::class)
            );
        });
    }
}
