<?php

namespace App\Filament\Admin\Widgets;

use App\Models\Device;
use App\Models\MonitoringLog;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

class BandwidthUsageChart extends ChartWidget
{
    protected static ?int $sort = 22;

    protected ?string $heading = 'Network Bandwidth Usage';
    protected ?string $pollingInterval = '15s';
    protected ?string $maxHeight = '300px';

    protected function getData(): array
    {
        $data = MonitoringLog::selectRaw("
            DATE_FORMAT(created_at, '%H:%i') as time,
            SUM(rx_rate) as total_rx,
            SUM(tx_rate) as total_tx
        ")
            ->where('created_at', '>=', now()->subHour())
            ->groupBy('time')
            ->orderBy('time')
            ->get();

        return [
            'datasets' => [
                [
                    'label' => 'Download (Mbps)',
                    'data' => $data->pluck('total_rx')->map(fn ($value) => $value / 1000000)->toArray(),
                    'borderColor' => '#10B981',
                    'fill' => 'start',
                    'backgroundColor' => 'rgba(16, 185, 129, 0.1)',
                ],
                [
                    'label' => 'Upload (Mbps)',
                    'data' => $data->pluck('total_tx')->map(fn ($value) => $value / 1000000)->toArray(),
                    'borderColor' => '#6366F1',
                    'fill' => 'start',
                    'backgroundColor' => 'rgba(99, 102, 241, 0.1)',
                ],
            ],
            'labels' => $data->pluck('time'),
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'ticks' => [
                        'callback' => "function(value) { return value + ' Mbps'; }",
                    ],
                ],
            ],
            'elements' => [
                'line' => [
                    'tension' => 0.2,
                ],
                'point' => [
                    'radius' => 0,
                ],
            ],
            'plugins' => [
                'legend' => [
                    'position' => 'bottom',
                ],
            ],
        ];
    }
}
