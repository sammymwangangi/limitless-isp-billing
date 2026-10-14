<?php

namespace App\Filament\Admin\Widgets;

use App\Services\Dashboard\DashboardMetrics;
use App\Services\Sms\AfricasTalkingProvider;
use App\Services\Sms\SmsProviderFactory;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Revenue-first KPIs for the active tenant. Sorted ahead of the network-health
 * widgets so the business numbers lead the dashboard.
 */
class BusinessOverviewWidget extends BaseWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $metrics = app(DashboardMetrics::class);

        return [
            Stat::make('Revenue Today', 'Ksh ' . number_format($metrics->revenueToday(), 2))
                ->description('Completed payments today')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('success'),

            Stat::make('Active Subscriptions', number_format($metrics->activeSubscriptions()))
                ->description('Currently active plans')
                ->descriptionIcon('heroicon-m-wifi')
                ->color('primary'),

            Stat::make('Online Now', number_format($metrics->onlineNow()))
                ->description('Devices seen in last 5 min')
                ->descriptionIcon('heroicon-m-signal')
                ->color('info'),

            Stat::make('SMS Credits', $this->smsCredits())
                ->description($this->smsCreditsDescription())
                ->descriptionIcon('heroicon-m-chat-bubble-left-right')
                ->color('warning'),
        ];
    }

    protected function smsCredits(): string
    {
        $tenant = tenant();

        if (! $tenant) {
            return 'N/A';
        }

        // Only Africa's Talking exposes a balance endpoint; others show N/A.
        try {
            $provider = app(SmsProviderFactory::class)->forTenant($tenant);
        } catch (\Throwable) {
            return 'Not configured';
        }

        if ($provider instanceof AfricasTalkingProvider) {
            return $provider->creditBalance() ?? 'N/A';
        }

        return 'N/A';
    }

    protected function smsCreditsDescription(): string
    {
        $provider = tenant()?->getSmsProvider();

        return match ($provider) {
            SmsProviderFactory::AFRICAS_TALKING => 'Africa\'s Talking balance',
            SmsProviderFactory::MOBILESYNC      => 'MobileSync (balance N/A)',
            default                             => 'No SMS provider set',
        };
    }
}
