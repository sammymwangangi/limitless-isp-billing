<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Models\User;
use App\Observers\UserObserver;
use App\Services\PaymentService;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // PaymentService is always bound to the currently-initialized tenant, so
        // Filament actions and `app(PaymentService::class)` transact on the active
        // ISP's own Daraja account. Resolving here (not as a singleton) ensures the
        // tenant is read at the moment of use, after tenancy has initialized.
        $this->app->bind(PaymentService::class, fn () => PaymentService::forCurrentTenant());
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
