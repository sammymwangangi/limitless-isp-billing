<?php

namespace App\Filament\Admin\Widgets;

use App\Services\UsageReportService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class UsageStatsWidget extends BaseWidget
{
    protected static ?int $sort = 30;

    protected function getStats(): array
    {
        $totals = app(UsageReportService::class)->totals();

        return [
            Stat::make('Total Data Used', $this->humanMb($totals['total_mb']))
                ->description('This billing cycle')
                ->color('info'),
            Stat::make('Active Subscribers', (string) $totals['active_subscribers'])
                ->color('success'),
            Stat::make('Avg per Subscriber', $this->humanMb((int) round($totals['avg_mb'])))
                ->color('gray'),
        ];
    }

    protected function humanMb(int $mb): string
    {
        return $mb >= 1024
            ? number_format($mb / 1024, 1) . ' GB'
            : $mb . ' MB';
    }
}
