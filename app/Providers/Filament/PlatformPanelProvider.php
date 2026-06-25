<?php

namespace App\Providers\Filament;

use App\Filament\Platform\Widgets\PlatformStatsOverview;
use App\Filament\Platform\Widgets\TenantGrowthChart;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class PlatformPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('platform')
            ->path('platform')
            ->login()
            ->colors([
                'primary'   => Color::Violet,
                'secondary' => Color::Slate,
            ])
            ->brandName('Limitless Platform')
            ->brandLogo(null)
            ->navigationGroups([
                'Tenants',
                'Billing',
                'Platform',
            ])
            ->discoverResources(
                in: app_path('Filament/Platform/Resources'),
                for: 'App\\Filament\\Platform\\Resources'
            )
            ->pages([
                Pages\Dashboard::class,
            ])
            ->widgets([
                PlatformStatsOverview::class,
                TenantGrowthChart::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->authGuard('platform');
    }
}
