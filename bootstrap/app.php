<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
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
