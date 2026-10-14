<?php

use App\Http\Controllers\TenantRegistrationController;
use App\Http\Controllers\WorkspaceLoginController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Central Domain Routes
|--------------------------------------------------------------------------
| These run on the central domain (localhost / limitless.co.ke).
| The /platform Filament panel is registered via PlatformPanelProvider.
|--------------------------------------------------------------------------
*/

foreach (array_values(array_unique(config('tenancy.central_domains', []))) as $index => $centralDomain) {
    Route::domain($centralDomain)->name($index === 0 ? '' : "central.{$index}.")->group(function () {
        Route::view('/', 'welcome')->name('home');
    });
}

Route::get('/login', fn() => redirect('/platform/login'));
Route::get('/sign-in', [WorkspaceLoginController::class, 'create'])->name('workspace.login');
Route::post('/sign-in', [WorkspaceLoginController::class, 'store'])->middleware('throttle:10,1')->name('workspace.login.submit');

// Self-service ISP trial signup
Route::get('/register', [TenantRegistrationController::class, 'create'])->name('register.create');
Route::post('/register', [TenantRegistrationController::class, 'store'])->middleware('throttle:5,1')->name('register');
