<?php

use App\Models\Customer;
use App\Models\Device;
use App\Models\Router;
use App\Services\RouterHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

function makeRouter(string $name, string $status = 'active'): Router
{
    return Router::create([
        'name' => $name, 'ip_address' => '10.0.0.1', 'nas_identifier' => $name,
        'type' => 'pppoe', 'api_port' => 8728, 'api_username' => 'api', 'api_password' => 'x',
        'status' => $status,
    ]);
}

function attachDevices(Router $router, int $active, int $suspended): void
{
    $customer = Customer::create([
        'name' => 'C', 'email' => uniqid() . '@e.com', 'phone' => '0700000000',
        'address' => 'A', 'city' => 'Nairobi', 'radius_username' => uniqid(), 'radius_password' => 'x',
    ]);

    foreach (range(1, $active) as $i) {
        Device::create(['customer_id' => $customer->id, 'router_id' => $router->id, 'mac_address' => "AA:00:00:00:00:0{$i}", 'type' => 'cpe', 'auth_type' => 'pppoe', 'username' => uniqid(), 'password' => 'x', 'status' => 'active']);
    }
    foreach (range(1, $suspended) as $i) {
        Device::create(['customer_id' => $customer->id, 'router_id' => $router->id, 'mac_address' => "BB:00:00:00:00:0{$i}", 'type' => 'cpe', 'auth_type' => 'pppoe', 'username' => uniqid(), 'password' => 'x', 'status' => 'suspended']);
    }
}

test('router health summary rolls up device counts and derives a health grade', function () {
    ['tenant' => $tenant] = $this->createTenant('routerhealth');
    tenancy()->initialize($tenant);

    $healthy = makeRouter('healthy');
    attachDevices($healthy, active: 9, suspended: 1); // 90% online

    $degraded = makeRouter('degraded');
    attachDevices($degraded, active: 5, suspended: 5); // 50% online

    $idle = makeRouter('idle'); // no devices

    $summary = app(RouterHealthService::class)->summary()->keyBy(fn ($r) => $r['router']->name);

    expect($summary['healthy']['total_devices'])->toBe(10)
        ->and($summary['healthy']['online_devices'])->toBe(9)
        ->and($summary['healthy']['health'])->toBe('healthy')
        ->and($summary['degraded']['health'])->toBe('degraded')
        ->and($summary['idle']['health'])->toBe('idle');

    $this->destroyTenant($tenant);
});

test('an offline or maintenance router reflects its status regardless of devices', function () {
    ['tenant' => $tenant] = $this->createTenant('routerstatus');
    tenancy()->initialize($tenant);

    $service = app(RouterHealthService::class);

    expect($service->deriveHealth(makeRouter('off', 'offline'), 10, 10))->toBe('down')
        ->and($service->deriveHealth(makeRouter('maint', 'maintenance'), 10, 10))->toBe('maintenance');

    $this->destroyTenant($tenant);
});

test('probing an unreachable router marks it offline and stamps last_checked_at', function () {
    ['tenant' => $tenant] = $this->createTenant('routerprobe');
    tenancy()->initialize($tenant);

    // Unroutable documentation IP → probe fails fast.
    $router = Router::create([
        'name' => 'unreachable', 'ip_address' => '192.0.2.1', 'nas_identifier' => 'x',
        'type' => 'pppoe', 'api_port' => 8728, 'api_username' => 'api', 'api_password' => 'x',
        'status' => 'active',
    ]);

    app(RouterHealthService::class)->refreshStatuses(timeout: 1);

    $router->refresh();
    expect($router->status)->toBe('offline')
        ->and($router->last_checked_at)->not->toBeNull();

    $this->destroyTenant($tenant);
})->skip(fn () => getenv('CI') !== false, 'network probe is environment-dependent');
