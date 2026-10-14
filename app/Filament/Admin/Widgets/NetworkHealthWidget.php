<?php

namespace App\Filament\Admin\Widgets;

use App\Models\NetworkHealthLog;
use App\Services\NetworkHealthService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;

class NetworkHealthWidget extends BaseWidget
{
    protected static ?int $sort = 20;

    protected ?string $pollingInterval = '15s';

    protected function getStats(): array
    {
        $summary = app(NetworkHealthService::class)->getNetworkHealthSummary();
        
        $avgLatency = round($summary['average_latency'], 2);
        $avgPacketLoss = round($summary['average_packet_loss'], 2);
        
        return [
            Stat::make('Network Health', $this->getHealthStatus($avgLatency, $avgPacketLoss))
                ->description($this->getHealthDescription($avgLatency, $avgPacketLoss))
                ->color($this->getHealthColor($avgLatency, $avgPacketLoss)),
                
            Stat::make('Average Latency', $avgLatency . ' ms')
                ->description('Network Response Time')
                ->chart($this->getLatencyTrend())
                ->color($this->getLatencyColor($avgLatency)),
                
            Stat::make('Packet Loss', $avgPacketLoss . '%')
                ->description('Data Transmission Quality')
                ->chart($this->getPacketLossTrend())
                ->color($this->getPacketLossColor($avgPacketLoss)),
                
            Stat::make('Active Alerts', $summary['devices_with_issues'])
                ->description('Devices Requiring Attention')
                ->color($summary['devices_with_issues'] > 0 ? 'danger' : 'success'),
        ];
    }

    protected function getHealthStatus(float $latency, float $packetLoss): string
    {
        if ($latency < 50 && $packetLoss < 1) {
            return 'Excellent';
        } elseif ($latency < 100 && $packetLoss < 5) {
            return 'Good';
        } elseif ($latency < 200 && $packetLoss < 10) {
            return 'Fair';
        } else {
            return 'Poor';
        }
    }

    protected function getHealthDescription(float $latency, float $packetLoss): string
    {
        $issues = [];
        
        if ($latency > 100) {
            $issues[] = 'High Latency';
        }
        if ($packetLoss > 5) {
            $issues[] = 'Packet Loss';
        }
        
        return empty($issues) 
            ? 'Network is performing well' 
            : 'Issues: ' . implode(', ', $issues);
    }

    protected function getHealthColor(float $latency, float $packetLoss): string
    {
        if ($latency > 200 || $packetLoss > 10) {
            return 'danger';
        } elseif ($latency > 100 || $packetLoss > 5) {
            return 'warning';
        } else {
            return 'success';
        }
    }

    protected function getLatencyColor(float $latency): string
    {
        if ($latency < 50) {
            return 'success';
        } elseif ($latency < 100) {
            return 'warning';
        } else {
            return 'danger';
        }
    }

    protected function getPacketLossColor(float $packetLoss): string
    {
        if ($packetLoss < 1) {
            return 'success';
        } elseif ($packetLoss < 5) {
            return 'warning';
        } else {
            return 'danger';
        }
    }

    protected function getLatencyTrend(): array
    {
        return Cache::remember(tenant()->id . ':latency_trend', 60, function () {
            return NetworkHealthLog::selectRaw('AVG(JSON_EXTRACT(metrics, "$.latency")) as avg_latency')
                ->where('created_at', '>=', now()->subHour())
                ->groupBy('id')
                ->orderBy('created_at', 'asc')
                ->limit(12)
                ->pluck('avg_latency')
                ->map(fn ($value) => round($value, 2))
                ->toArray();
        });
    }

    protected function getPacketLossTrend(): array
    {
        return Cache::remember(tenant()->id . ':packet_loss_trend', 60, function () {
            return NetworkHealthLog::selectRaw('AVG(JSON_EXTRACT(metrics, "$.packet_loss")) as avg_packet_loss')
                ->where('created_at', '>=', now()->subHour())
                ->groupBy('id')
                ->orderBy('created_at', 'asc')
                ->limit(12)
                ->pluck('avg_packet_loss')
                ->map(fn ($value) => round($value, 2))
                ->toArray();
        });
    }
}
