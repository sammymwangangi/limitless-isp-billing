<?php

use Illuminate\Support\Facades\Route;
use App\Filament\Admin\Pages\NetworkTopology;

Route::get('/', function () {
    return redirect('/admin');
});

// Redirect /login to admin panel login
Route::get('/login', function () {
    return redirect('/admin/login');
});

// Network topology updates
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/admin/network-topology/updates', [NetworkTopology::class, 'getTopologyUpdates'])
        ->name('admin.network-topology.updates');
});
