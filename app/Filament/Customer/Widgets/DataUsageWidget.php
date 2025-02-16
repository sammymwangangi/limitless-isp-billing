<?php

namespace App\Filament\Customer\Widgets;

use App\Models\Subscription;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

class DataUsageWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;
    protected static ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        try {
            $subscription = Subscription::query()
                ->where('status', 'active')
                ->whereHas('customer', function ($query) {
                    $query->whereHas('users', function ($query) {
                        $query->where('id', auth()->id());
                    });
                })
                ->with('package')
                ->first();
        } catch (\Exception $e) {
            return [
                Stat::make('Data Usage')
                    ->description('Unable to fetch usage data')
                    ->color('gray'),
            ];
        }

        if (!$subscription || !$subscription->package->data_cap_mb) {
            return [
                Stat::make('Current Usage', 'No active subscription')
                    ->description('or unlimited data plan')
                    ->color('gray'),
            ];
        }

        $usedGB = round($subscription->data_used_mb / 1024, 2);
        $capGB = round($subscription->package->data_cap_mb / 1024, 2);
        $percentage = round(($subscription->data_used_mb / $subscription->package->data_cap_mb) * 100, 1);

        $color = match(true) {
            $percentage >= 90 => 'danger',
            $percentage >= 75 => 'warning',
            default => 'success',
        };

        return [
            Stat::make('Current Usage', "{$usedGB} GB / {$capGB} GB")
                ->description("{$percentage}% Used")
                ->descriptionIcon('heroicon-m-signal')
                ->color($color)
                ->chart([
                    min(100, $percentage),
                    max(0, 100 - $percentage)
                ]),
        ];
    }
}
