<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Pages\CaptivePortalSettings;
use App\Filament\Admin\Pages\NetworkTopology;
use App\Filament\Admin\Pages\PaymentMethodSettings;
use App\Filament\Admin\Pages\ProfileBranding;
use App\Filament\Admin\Pages\SmsPreferences;
use App\Http\Middleware\EnsureTenantIsActive;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Spatie\Permission\Middleware\RoleMiddleware;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile()
            ->colors([
                'primary' => Color::Indigo,
                'secondary' => Color::Slate,
            ])
            ->brandName(fn (): string => (string) (tenant('name') ?: 'ISP Billing System'))
            ->brandLogo(function (): ?string {
                $logo = tenant('logo');

                return is_string($logo) && $logo !== ''
                    ? Storage::disk('public')->url($logo)
                    : null;
            })
            ->brandLogoHeight('2.5rem')
            ->navigationGroups([
                'Client Services',
                'Communications',
                'Network Operations',
                'Financial Management',
                'Settings',
                'System Security',
            ])
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\\Filament\\Admin\\Resources')
            ->discoverResources(in: app_path('Filament/Resources/Shield'), for: 'App\\Filament\\Resources\\Shield')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Pages\Dashboard::class,
                \App\Filament\Admin\Pages\GettingStarted::class,
                NetworkTopology::class,
                ProfileBranding::class,
                CaptivePortalSettings::class,
                PaymentMethodSettings::class,
                SmsPreferences::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\\Filament\\Admin\\Widgets')
            // ->widgets([
            //     Widgets\AccountWidget::class,
            //     Widgets\FilamentInfoWidget::class,
            // ])
            ->middleware([
                InitializeTenancyBySubdomain::class,
                PreventAccessFromCentralDomains::class,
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
                RoleMiddleware::class.':super-admin|admin|staff',
                EnsureTenantIsActive::class,
            ])
            ->authGuard('web')
            ->plugins([
                FilamentShieldPlugin::make(),
            ]);
    }
}
