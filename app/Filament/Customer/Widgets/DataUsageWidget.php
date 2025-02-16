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
            $user = auth()->user();
            \Illuminate\Support\Facades\Log::info('DataUsageWidget - User', ['id' => $user->id, 'email' => $user->email]);
            
            $customer = $user->customer;
            \Illuminate\Support\Facades\Log::info('DataUsageWidget - Customer', ['found' => (bool)$customer, 'customer_id' => $customer?->id]);
            
            if (!$customer) {
                throw new \Exception('No customer found for user');
            }

            $subscription = Subscription::query()
                ->where('status', 'active')
                ->where('customer_id', $customer->id)
                ->with('package')
                ->first();
                
            \Illuminate\Support\Facades\Log::info('DataUsageWidget - Subscription', [
                'found' => (bool)$subscription,
                'subscription_id' => $subscription?->id,
                'status' => $subscription?->status,
                'package' => $subscription?->package?->name
            ]);
        } catch (\Exception $e) {
            return [
                Stat::make('Data Usage', 'Error')
                    ->description('Unable to fetch usage data')
                    ->color('gray'),
            ];
        }

        if (!$subscription) {
            return [
                Stat::make('Current Usage', 'No active subscription')
                    ->description('No active package found')
                    ->color('gray'),
            ];
        }

        if (!$subscription->package->data_cap_mb) {
            return [
                Stat::make('Current Usage', 'Unlimited')
                    ->description($subscription->package->name)
                    ->color('success'),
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
