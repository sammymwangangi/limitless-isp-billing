<?php

namespace App\Filament\Admin\Widgets;

use App\Models\NetworkHealthLog;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

class NetworkUtilizationChart extends ChartWidget
{
    protected static ?int $sort = 23;

    protected ?string $heading = 'Network Utilization';
    protected ?string $pollingInterval = '15s';
    protected ?string $maxHeight = '300px';

    protected function getData(): array
    {
        $data = NetworkHealthLog::selectRaw("
            DATE_FORMAT(created_at, '%H:%i') as time,
            AVG(JSON_EXTRACT(metrics, '$.interface_status.tx_bytes')) as tx_bytes,
            AVG(JSON_EXTRACT(metrics, '$.interface_status.rx_bytes')) as rx_bytes
        ")
            ->where('created_at', '>=', now()->subHour())
            ->groupBy('time')
            ->orderBy('time')
            ->get();

        // Convert bytes to Mbps
        $txData = $data->map(function ($item) {
            return $item->tx_bytes ? round(($item->tx_bytes * 8) / 1000000, 2) : 0;
        });

        $rxData = $data->map(function ($item) {
            return $item->rx_bytes ? round(($item->rx_bytes * 8) / 1000000, 2) : 0;
        });

        return [
            'datasets' => [
                [
                    'label' => 'Upload (Mbps)',
                    'data' => $txData,
                    'borderColor' => '#10B981',
                    'backgroundColor' => 'rgba(16, 185, 129, 0.1)',
                    'fill' => true,
                ],
                [
                    'label' => 'Download (Mbps)',
                    'data' => $rxData,
                    'borderColor' => '#6366F1',
                    'backgroundColor' => 'rgba(99, 102, 241, 0.1)',
                    'fill' => true,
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
                    'radius' => 1,
                ],
            ],
            'plugins' => [
                'legend' => [
                    'position' => 'bottom',
                ],
                'tooltip' => [
                    'callbacks' => [
                        'label' => "function(context) {
                            return context.dataset.label + ': ' + context.parsed.y + ' Mbps';
                        }",
                    ],
                ],
            ],
        ];
    }
}
