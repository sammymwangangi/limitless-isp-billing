<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Monitor RADIUS usage every hour
        $schedule->command('radius:monitor-usage')->hourly();

        // Check usage alerts every 6 hours
        $schedule->call(function () {
            app(\App\Services\UsageAlertService::class)->checkUsageAlerts();
        })->everySixHours();

        // Monitor devices every minute
        $schedule->command('network:monitor-devices')->everyMinute();

        // Check for service expiry every hour
        $schedule->command('network:check-expiry')->hourly();

        // Send renewal reminders and transition due subscriptions to payment,
        // across every tenant, once a day.
        $schedule->command('subscriptions:process-renewals')
            ->dailyAt('08:00')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/renewals.log'));

        // Platform billing: raise tenant setup/subscription invoices and suspend
        // tenants past the grace period, once a day.
        $schedule->command('tenants:bill')
            ->dailyAt('06:00')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/tenant-billing.log'));

        // Apply bandwidth rules every minute
        $schedule->command('bandwidth:apply-rules')
            ->everyMinute()
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/bandwidth-rules.log'));

        // Apply fair usage policy every 5 minutes
        $schedule->command('bandwidth:fair-usage')
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/fair-usage.log'));

        // Monitor network health every minute
        $schedule->command('network:monitor-health')
            ->everyMinute()
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/network-health.log'));

        // Probe router reachability across every tenant every 5 minutes
        $schedule->command('network:monitor-routers')
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/router-health.log'));
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');
    }
}
