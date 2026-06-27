<?php

namespace App\Filament\Admin\Widgets;

use App\Models\Device;
use App\Services\DeviceMonitoringService;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;

class DeviceStatusWidget extends BaseWidget
{
    protected static ?int $sort = 21;

    protected ?string $pollingInterval = '15s';

    protected function getStats(): array
    {
        $totalDevices = Device::count();
        $tenantId = tenant()->id;
        $onlineDevices = Cache::remember("{$tenantId}:online_devices_count", 60, function () {
            return Device::where('last_seen', '>=', now()->subMinutes(5))->count();
        });
        $offlineDevices = $totalDevices - $onlineDevices;

        $criticalSignal = Cache::remember("{$tenantId}:critical_signal_devices", 60, function () {
            return Device::whereHas('latestMonitoringLog', function ($query) {
                $query->where('signal_strength', '<', -80);
            })->count();
        });

        return [
            Stat::make('Total Devices', $totalDevices)
                ->description('All registered devices')
                ->color('gray'),
                
            Stat::make('Online Devices', $onlineDevices)
                ->description('Active in last 5 minutes')
                ->color('success')
                ->chart([
                    $onlineDevices,
                    $offlineDevices,
                ]),
                
            Stat::make('Critical Signal', $criticalSignal)
                ->description('Devices with poor signal')
                ->color('danger'),
        ];
    }
}
