<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Widgets\BandwidthUsageChart;
use App\Filament\Admin\Widgets\DeviceMonitoringTable;
use App\Filament\Admin\Widgets\DeviceStatusWidget;
use Filament\Pages\Page;

class DeviceMonitoring extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-signal';
    protected static ?string $navigationLabel = 'Device Monitoring';
    protected static ?string $title = 'Device Monitoring Dashboard';
    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.admin.pages.device-monitoring';

    protected function getHeaderWidgets(): array
    {
        return [
            DeviceStatusWidget::class,
        ];
    }

    protected function getFooterWidgets(): array
    {
        return [
            BandwidthUsageChart::class,
            DeviceMonitoringTable::class,
        ];
    }
}
