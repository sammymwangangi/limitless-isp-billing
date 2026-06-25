<?php

use App\Http\Controllers\TenantRegistrationController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Central Domain Routes
|--------------------------------------------------------------------------
| These run on the central domain (localhost / limitless.co.ke).
| The /platform Filament panel is registered via PlatformPanelProvider.
|--------------------------------------------------------------------------
*/

Route::get('/', fn() => redirect('/register'));
Route::get('/login', fn() => redirect('/platform/login'));

// Self-service ISP trial signup
Route::get('/register', [TenantRegistrationController::class, 'create'])->name('register.create');
Route::post('/register', [TenantRegistrationController::class, 'store'])->name('register');
