<?php

use App\Models\Router;
use App\Models\RouterConnection;
use App\Services\RouterApi;
use App\Services\RouterRegistration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

function approvedConnection(Router $router, string $ip): RouterConnection
{
    return RouterConnection::create([
        'tenant_id' => tenant('id'), 'router_uuid' => $router->onboarding_id,
        'source_ip' => $ip, 'https_port' => 8443,
        'api_username' => 'monitor', 'api_password' => 'private-monitor-password',
        'radius_secret' => 'private-radius-secret', 'certificate_pem' => 'test-certificate',
    ]);
}

test('registration cannot inject a management address credentials or a connected status', function () {
    ['tenant' => $tenant] = $this->createTenant('routerregister');
    tenancy()->initialize($tenant);
    Http::preventStrayRequests();
    try {
        $router = app(RouterRegistration::class)->save([
            'name' => 'Shop', 'type' => 'both', 'ip_address' => '169.254.169.254',
            'api_username' => 'admin', 'api_password' => 'injected', 'status' => 'active',
            'onboarding_id' => 'attacker-chosen', 'connection_verified_at' => now(),
        ]);
        expect($router->status)->toBe('pending')
            ->and($router->ip_address)->toBeNull()
            ->and($router->api_password)->toBeNull()
            ->and($router->connection_verified_at)->toBeNull()
            ->and($router->onboarding_id)->not->toBe('attacker-chosen');
        expect(app(RouterApi::class)->verify($router))->toBeFalse();
        Http::assertNothingSent();
    } finally { $this->destroyTenant($tenant); }
});

test('router credentials and management requests cannot cross ISP boundaries', function () {
    ['tenant' => $a] = $this->createTenant('routerispa');
    ['tenant' => $b] = $this->createTenant('routerispb');
    $api = app(RouterApi::class);
    Http::fake(['https://192.0.2.10:8443/*' => Http::response([['name' => 'ISP A router']])]);
    try {
        tenancy()->initialize($a);
        $routerA = app(RouterRegistration::class)->save(['name' => 'A', 'type' => 'both']);
        $connection = approvedConnection($routerA, '192.0.2.10');
        expect($connection->getRawOriginal('api_password'))->not->toBe('private-monitor-password');
        expect($connection->toArray())->not->toHaveKeys(['api_password', 'radius_secret', 'certificate_pem']);
        expect($api->verify($routerA))->toBeTrue();
        Http::assertSent(fn ($request) => $request->url() === 'https://192.0.2.10:8443/rest/system/identity/print');
        expect($routerA->fresh()->connection_verified_at)->not->toBeNull();

        tenancy()->initialize($b);
        $routerB = app(RouterRegistration::class)->save(['name' => 'B', 'type' => 'pppoe']);
        expect($routerB->id)->toBe($routerA->id); // Same row ID in separate ISP databases.
        Http::fake();
        expect(fn () => $api->connection($routerA))->toThrow(RuntimeException::class);
        expect($api->verify($routerB))->toBeFalse();
        expect(fn () => app(RouterRegistration::class)->save(['name' => 'hijacked'], $routerA))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Http::assertNothingSent();
        expect($routerB->fresh()->name)->toBe('B');
        expect(fn () => approvedConnection($routerB, '192.0.2.10'))->toThrow(\Illuminate\Database\QueryException::class);
        expect(RouterConnection::where('source_ip', '192.0.2.10')->value('tenant_id'))->toBe($a->id);
    } finally {
        $this->destroyTenant($a);
        $this->destroyTenant($b);
    }
});

test('redirects errors and revoked enrollment never pass the connection test', function () {
    ['tenant' => $tenant] = $this->createTenant('routerfailure');
    tenancy()->initialize($tenant);
    try {
        $router = app(RouterRegistration::class)->save(['name' => 'Lab', 'type' => 'both']);
        $connection = approvedConnection($router, '192.0.2.20');
        Http::fake(['*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/'])]);
        expect(app(RouterApi::class)->verify($router))->toBeFalse();
        Http::fake(['*' => Http::response(['error' => 401], 401)]);
        expect(app(RouterApi::class)->verify($router))->toBeFalse();
        $connection->update(['revoked_at' => now()]);
        Http::fake();
        expect(app(RouterApi::class)->verify($router))->toBeFalse();
        expect(fn () => app(RouterApi::class)->request($router, '/system/reset-configuration'))->toThrow(RuntimeException::class);
        Http::assertNothingSent();
    } finally { $this->destroyTenant($tenant); }
});
