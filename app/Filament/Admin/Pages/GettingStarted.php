<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Resources\CustomerResource;
use App\Filament\Admin\Resources\DeviceResource;
use App\Filament\Admin\Resources\PackageResource;
use App\Filament\Admin\Resources\RouterResource;
use Filament\Pages\Page;

class GettingStarted extends Page
{
    protected static ?string $navigationLabel = 'Getting started';
    protected static ?string $title = 'Getting started';
    protected static ?int $navigationSort = -10;
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-rocket-launch';
    protected string $view = 'filament.admin.pages.getting-started';

    protected function getViewData(): array
    {
        return ['links' => [
            'routers' => RouterResource::getUrl(), 'devices' => DeviceResource::getUrl(),
            'packages' => PackageResource::getUrl(), 'customers' => CustomerResource::getUrl(),
            'payments' => PaymentMethodSettings::getUrl(), 'portal' => CaptivePortalSettings::getUrl(),
        ], 'radiusAddress' => config('platform.radius_address'), 'portalHost' => tenant('id').'.'.config('platform.domain')];
    }
}
