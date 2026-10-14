<?php

use App\Http\Controllers\Api\MpesaC2bController;
use App\Http\Controllers\Api\MpesaCallbackController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// M-Pesa Routes
Route::post('mpesa/callback', [MpesaCallbackController::class, 'handleCallback'])->name('api.mpesa.callback');

// M-Pesa C2B (paybill/till) — tenant resolved from BusinessShortCode
Route::post('mpesa/c2b/validation', [MpesaC2bController::class, 'validation'])->name('api.mpesa.c2b.validation');
Route::post('mpesa/c2b/confirmation', [MpesaC2bController::class, 'confirmation'])->name('api.mpesa.c2b.confirmation');
