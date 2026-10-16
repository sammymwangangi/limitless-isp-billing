<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Caddy on-demand TLS: only issue certificates for hosts we serve.
            // Registered outside the web group (no tenancy/session); Caddy blocks it externally.
            Illuminate\Support\Facades\Route::get('/_internal/tls-ask', App\Http\Controllers\TlsAskController::class);
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        // The app is only reachable through the Caddy reverse proxy on the Docker network.
        $middleware->trustProxies(at: '*');

        // Initialize tenancy before the session starts so every web request
        // (including Livewire update endpoints) uses the correct tenant DB.
        $middleware->prependToGroup('web', \App\Http\Middleware\InitializeTenancyForWeb::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })
    ->withProviders([
        App\Providers\TenancyServiceProvider::class,
        App\Providers\Filament\PlatformPanelProvider::class,
    ])
    ->create();
