<?php

declare(strict_types=1);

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
    Route::get('/up', fn() => response()->json([
        'tenant' => tenant('id'),
        'name'   => tenant('name'),
        'status' => 'ok',
    ]));

    // Tenant root — redirect to their Filament admin panel
    Route::get('/', fn() => redirect('/admin'));

    // Trial expired page — must be accessible without Filament auth
    Route::get('/trial-expired', fn() => view('trial-expired'))->name('tenant.trial-expired');
});
