<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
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
        // Force asset/URL generation to use the actual request host so that
        // CSS/JS loaded on tenant subdomains (fastwifi.limitless-isp-billing.test)
        // are not generated pointing to the central APP_URL domain.
        if (! app()->runningInConsole() && ! app()->runningUnitTests()) {
            URL::forceRootUrl(request()->getSchemeAndHttpHost());
        }

        User::observe(UserObserver::class);

        // Register custom SMS notification channel
        \Illuminate\Support\Facades\Notification::extend('custom-sms', function ($app) {
            return new \App\Notifications\Channels\SmsChannel(
                $app->make(\App\Services\SmsService::class)
            );
        });
    }
}
