<?php

declare(strict_types=1);

use App\Http\Controllers\CaptivePortalController;
use App\Http\Controllers\TenantAssetController;
use Illuminate\Support\Facades\Route;
use Stancl\Tenancy\Middleware\InitializeTenancyBySubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
| All routes here run inside a tenant context — the database connection
| is automatically switched to the tenant's own database.
|
| Filament admin and customer panels are registered via their
| PanelProviders and pick up this middleware automatically.
|--------------------------------------------------------------------------
*/

Route::middleware([
    'web',
    InitializeTenancyBySubdomain::class,
    PreventAccessFromCentralDomains::class,
])->group(function () {

    // Health check — useful for uptime monitoring per tenant
    Route::get('/up', fn () => response()->json([
        'tenant' => tenant('id'),
        'name' => tenant('name'),
        'status' => 'ok',
    ]));

    // Tenant root — redirect to their Filament admin panel
    Route::get('/portal', [CaptivePortalController::class, 'show'])->name('portal.show');
    Route::get('/portal/connect', [CaptivePortalController::class, 'connect'])
        ->middleware('throttle:30,1')->name('portal.connect');
    Route::post('/portal/login', [CaptivePortalController::class, 'login'])
        ->middleware('throttle:5,1')->name('portal.login');
    Route::post('/portal/checkout', [CaptivePortalController::class, 'checkout'])
        ->middleware('throttle:10,1')
        ->name('portal.checkout');
    Route::get('/portal/payment/{checkoutRequestId}', [CaptivePortalController::class, 'paymentStatus'])
        ->middleware('throttle:60,1')
        ->name('portal.payment.status');
    Route::post('/portal/voucher', [CaptivePortalController::class, 'redeem'])
        ->middleware('throttle:10,1')->name('portal.voucher.redeem');
    Route::get('/tenant-assets/{path}', TenantAssetController::class)
        ->where('path', '.*')
        ->name('tenant.asset');
    Route::get('/portal-assets/{path}', TenantAssetController::class)
        ->where('path', '.*')
        ->name('portal.asset');

    Route::get('/', fn () => redirect('/admin'));

    // Trial expired page — must be accessible without Filament auth
    Route::get('/trial-expired', fn () => view('trial-expired'))->name('tenant.trial-expired');
});
