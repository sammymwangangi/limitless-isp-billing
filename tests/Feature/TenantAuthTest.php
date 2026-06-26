<?php

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

afterEach(function () {
    Auth::guard('web')->logout();

    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

// ---------------------------------------------------------------------------
// Password verification
// ---------------------------------------------------------------------------

test('correct credentials authenticate within the tenant context', function () {
    ['tenant' => $tenant, 'user' => $user] = $this->createTenant('alphanet', [
        'email'    => 'admin@alphanet.com',
        'password' => Hash::make('Secret123!'),
        'type'     => 'admin',
    ]);

    tenancy()->initialize($tenant);

    $result = Auth::guard('web')->attempt([
        'email'    => 'admin@alphanet.com',
        'password' => 'Secret123!',
    ]);

    expect($result)->toBeTrue();

    $this->destroyTenant($tenant);
});

test('wrong password is rejected within the tenant context', function () {
    ['tenant' => $tenant, 'user' => $user] = $this->createTenant('betanet', [
        'email'    => 'admin@betanet.com',
        'password' => Hash::make('CorrectPass1!'),
        'type'     => 'admin',
    ]);

    tenancy()->initialize($tenant);

    $result = Auth::guard('web')->attempt([
        'email'    => 'admin@betanet.com',
        'password' => 'WrongPass!',
    ]);

    expect($result)->toBeFalse();

    $this->destroyTenant($tenant);
});

test('non-existent user cannot authenticate', function () {
    ['tenant' => $tenant] = $this->createTenant('gammanet');

    tenancy()->initialize($tenant);

    $result = Auth::guard('web')->attempt([
        'email'    => 'ghost@gammanet.com',
        'password' => 'AnyPassword1!',
    ]);

    expect($result)->toBeFalse();

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Panel access control via canAccessPanel()
// ---------------------------------------------------------------------------

test('admin type user can access the admin panel', function () {
    ['tenant' => $tenant, 'user' => $user] = $this->createTenant('deltanet', [
        'email'    => 'admin@deltanet.com',
        'password' => Hash::make('pass'),
        'type'     => 'admin',
    ]);

    tenancy()->initialize($tenant);

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeTrue();

    $this->destroyTenant($tenant);
});

test('staff type user can access the admin panel', function () {
    ['tenant' => $tenant, 'user' => $user] = $this->createTenant('epsilonet', [
        'email'    => 'staff@epsilonet.com',
        'password' => Hash::make('pass'),
        'type'     => 'staff',
    ]);

    tenancy()->initialize($tenant);

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeTrue();

    $this->destroyTenant($tenant);
});

test('customer type user cannot access the admin panel', function () {
    ['tenant' => $tenant, 'user' => $user] = $this->createTenant('zetanet', [
        'email'    => 'cust@zetanet.com',
        'password' => Hash::make('pass'),
        'type'     => 'customer',
    ]);

    tenancy()->initialize($tenant);

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();

    $this->destroyTenant($tenant);
});

test('admin type user can access the platform panel', function () {
    // User::canAccessPanel() maps type=admin → platform panel. Admins are ISP
    // owners who manage their organisation via the central platform panel.
    ['tenant' => $tenant, 'user' => $user] = $this->createTenant('etanet', [
        'email'    => 'admin@etanet.com',
        'password' => Hash::make('pass'),
        'type'     => 'admin',
    ]);

    tenancy()->initialize($tenant);

    expect($user->canAccessPanel(Filament::getPanel('platform')))->toBeTrue();

    $this->destroyTenant($tenant);
});

test('staff type user cannot access the platform panel', function () {
    ['tenant' => $tenant, 'user' => $user] = $this->createTenant('thetanet', [
        'email'    => 'staff@thetanet.com',
        'password' => Hash::make('pass'),
        'type'     => 'staff',
    ]);

    tenancy()->initialize($tenant);

    expect($user->canAccessPanel(Filament::getPanel('platform')))->toBeFalse();

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Tenant isolation — users do not leak across tenant databases
// ---------------------------------------------------------------------------

test('a user in one tenant database is not visible in another', function () {
    ['tenant' => $tenantA, 'user' => $userA] = $this->createTenant('iotaisp', [
        'email'    => 'admin@iota.com',
        'password' => Hash::make('pass'),
        'type'     => 'admin',
    ]);

    ['tenant' => $tenantB] = $this->createTenant('kappaisp');

    tenancy()->initialize($tenantB);

    expect(User::where('email', 'admin@iota.com')->exists())->toBeFalse();

    $this->destroyTenant($tenantA);
    $this->destroyTenant($tenantB);
});

// ---------------------------------------------------------------------------
// InitializeTenancyForWeb middleware
// ---------------------------------------------------------------------------

test('InitializeTenancyForWeb skips central domains and passes through', function () {
    $middleware = new \App\Http\Middleware\InitializeTenancyForWeb();

    $request = \Illuminate\Http\Request::create('/platform/login', 'GET');
    $request->headers->set('HOST', 'limitless-isp-billing.test');

    $called = false;
    $middleware->handle($request, function () use (&$called) {
        $called = true;

        return response('ok');
    });

    expect($called)->toBeTrue()
        ->and(tenancy()->initialized)->toBeFalse();
});

test('InitializeTenancyForWeb initializes tenancy for a known tenant subdomain', function () {
    ['tenant' => $tenant] = $this->createTenant('lambdaisp');

    $middleware = new \App\Http\Middleware\InitializeTenancyForWeb();

    $request = \Illuminate\Http\Request::create('/admin/login', 'GET');
    $request->headers->set('HOST', 'lambdaisp.' . env('CENTRAL_DOMAIN', 'limitless-isp-billing.test'));

    $middleware->handle($request, fn () => response('ok'));

    expect(tenancy()->initialized)->toBeTrue()
        ->and(tenant('id'))->toBe('lambdaisp');

    $this->destroyTenant($tenant);
});
