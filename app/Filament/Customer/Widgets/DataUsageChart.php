<?php

namespace App\Filament\Customer\Widgets;

use App\Models\Subscription;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

class DataUsageChart extends ChartWidget
{
    protected static ?string $heading = 'Data Usage History';
    protected static ?int $sort = 2;
    protected static ?string $pollingInterval = '60s';

    protected function getData(): array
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
                'datasets' => [
                    [
                        'label' => 'Daily Usage (GB)',
                        'data' => [],
                    ],
                ],
                'labels' => [],
            ];
        }

        if (!$subscription) {
            return [
                'datasets' => [
                    [
                        'label' => 'Daily Usage (GB)',
                        'data' => [],
                    ],
                ],
                'labels' => [],
            ];
        }

        // Get daily usage for the last 30 days
        $dailyUsage = $this->getDailyUsage($subscription);
        
        return [
            'datasets' => [
                [
                    'label' => 'Daily Usage (GB)',
                    'data' => array_values($dailyUsage['usage']),
                    'borderColor' => 'rgb(59, 130, 246)',
                    'fill' => 'start',
                    'backgroundColor' => 'rgba(59, 130, 246, 0.1)',
                ],
            ],
            'labels' => array_values($dailyUsage['dates']),
        ];
    }

    protected function getDailyUsage($subscription): array
    {
        $dates = [];
        $usage = [];
        
        // Get RADIUS accounting data for the last 30 days
        $records = app(\App\Services\RadiusService::class)
            ->getDailyUsageHistory($subscription->customer, 30);

        // Format data for chart
        foreach ($records as $record) {
            $dates[] = Carbon::parse($record->date)->format('M d');
            $usage[] = round($record->total_bytes / 1024 / 1024 / 1024, 2); // Convert to GB
        }

        return [
            'dates' => $dates,
            'usage' => $usage,
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
