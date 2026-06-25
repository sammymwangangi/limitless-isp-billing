<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Widgets\NetworkHealthWidget;
use App\Filament\Admin\Widgets\NetworkUtilizationChart;
use Filament\Pages\Page;

class NetworkMonitoring extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-signal';
    protected static ?string $navigationLabel = 'Network Monitoring';
    protected static ?string $title = 'Network Health Monitoring';
    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.admin.pages.network-monitoring';

    protected function getHeaderWidgets(): array
    {
        return [
            NetworkHealthWidget::class,
        ];
    }

    protected function getFooterWidgets(): array
    {
        return [
            NetworkUtilizationChart::class,
        ];
    }
}
