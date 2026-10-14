<?php

namespace App\Filament\Platform\Widgets;

use App\Models\Tenant;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PlatformStatsOverview extends BaseWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $total      = Tenant::count();
        $active     = Tenant::where('is_active', true)->count();
        $onTrial    = Tenant::where('plan', 'trial')->where('trial_ends_at', '>', now())->count();
        $expiringSoon = Tenant::where('plan', 'trial')
            ->whereBetween('trial_ends_at', [now(), now()->addDays(3)])
            ->count();
        $suspended  = Tenant::where('is_active', false)->count();
        $paying     = Tenant::where('is_active', true)->whereNotIn('plan', ['trial'])->count();

        return [
            Stat::make('Total Tenants', $total)
                ->description('All registered ISPs')
                ->color('primary')
                ->icon('heroicon-o-building-office-2'),

            Stat::make('Active', $active)
                ->description("{$paying} paying · {$onTrial} on trial")
                ->color('success')
                ->icon('heroicon-o-check-circle'),

            Stat::make('Trials Expiring', $expiringSoon)
                ->description('Within the next 3 days')
                ->color($expiringSoon > 0 ? 'warning' : 'success')
                ->icon('heroicon-o-clock'),

            Stat::make('Suspended', $suspended)
                ->description('Inactive tenants')
                ->color($suspended > 0 ? 'danger' : 'gray')
                ->icon('heroicon-o-x-circle'),
        ];
    }
}
