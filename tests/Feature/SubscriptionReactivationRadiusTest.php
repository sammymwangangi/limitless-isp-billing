<?php

use App\Events\SubscriptionActivated;
use App\Listeners\HandleSubscriptionActivation;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Subscription;
use App\Services\Sms\SmsProviderFactory;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

/**
 * Point the 'radius' connection at an isolated in-memory sqlite DB and build the
 * minimal FreeRADIUS tables the listener touches. This verifies OUR SQL (which
 * rows we write/delete) — not FreeRADIUS's own auth behaviour, which is proven
 * separately with radtest against a real server.
 */
beforeEach(function () {
    config()->set('database.connections.radius', [
        'driver'   => 'sqlite',
        'database' => ':memory:',
        'prefix'   => '',
    ]);

    DB::purge('radius');

    foreach (['radcheck', 'radreply'] as $table) {
        Schema::connection('radius')->dropIfExists($table);
        Schema::connection('radius')->create($table, function ($t) {
            $t->increments('id');
            $t->string('username');
            $t->string('attribute');
            $t->string('op', 2)->default(':=');
            $t->string('value');
        });
    }
});

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

function radiusReactivationRun(Subscription $subscription): void
{
    (new HandleSubscriptionActivation(app(SmsService::class)))
        ->handle(new SubscriptionActivated($subscription));
}

function radcheckRows(string $username): \Illuminate\Support\Collection
{
    return collect(
        DB::connection('radius')->table('radcheck')->where('username', \App\Services\Radius\RadiusIdentity::username($username))->get()
    );
}

test('activation succeeds without an optional SMS gateway', function () {
    Http::fake();
    ['tenant' => $tenant] = $this->createTenant('nosmsactivate');
    tenancy()->initialize($tenant);
    $customer = Customer::create([
        'name' => 'Sandbox customer', 'email' => 'sandbox@example.test',
        'phone' => '254700111333', 'address' => 'Lab', 'city' => 'Nairobi',
        'radius_username' => 'sandbox-nosms', 'radius_password' => 'test-password',
        'is_active' => true,
    ]);
    $package = Package::create([
        'name' => 'Sandbox Wi-Fi', 'price' => 10, 'validity_days' => 1,
        'upload_speed' => 2, 'download_speed' => 5,
    ]);
    $subscription = Subscription::create([
        'customer_id' => $customer->id, 'package_id' => $package->id,
        'status' => 'active', 'price' => 10, 'start_date' => now(),
        'end_date' => now()->addDay(), 'next_billing_date' => now()->addDay(),
    ]);
    radiusReactivationRun($subscription);
    expect($subscription->fresh()->custom_attributes['radius_provisioned_at'])->not->toBeEmpty()
        ->and($subscription->fresh()->end_date->format('H:i:s'))->toBe($subscription->end_date->format('H:i:s'))
        ->and(radcheckRows('sandbox-nosms')->firstWhere('attribute', 'Expiration')->value)->toBe((string) $subscription->end_date->timestamp)
        ->and(radcheckRows('sandbox-nosms')->firstWhere('attribute', 'Cleartext-Password')->value)->toBe('test-password');
    Http::assertNothingSent();
    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// The reactivation landmine: a renewal must lift the suspension block.
// ---------------------------------------------------------------------------

test('reactivating a suspended customer restores access and clears the RADIUS reject', function () {
    Http::fake(['*mobilesync*' => Http::response(['success' => true], 200)]);

    ['tenant' => $tenant] = $this->createTenant('reactradius');
    $tenant->setSmsProvider(SmsProviderFactory::MOBILESYNC);
    $tenant->setMobilesyncCredentials(['api_key' => 'K', 'sender_id' => 'ISP', 'client_id' => 'C']);

    tenancy()->initialize($tenant);

    $customer = Customer::create([
        'name'            => 'Suspended Cust',
        'email'           => 'susp@example.com',
        'phone'           => '254700111222',
        'address'         => 'Test Address',
        'city'            => 'Nairobi',
        'radius_username' => 'susp.user',
        'radius_password' => 'newpass',
        'is_active'       => false, // suspension left the record inactive
    ]);

    $package = Package::create([
        'name'           => 'Home 10',
        'price'          => 1500,
        'validity_days'  => 30,
        'upload_speed'   => 10,
        'download_speed' => 20,
    ]);

    $subscription = Subscription::create([
        'customer_id'       => $customer->id,
        'package_id'        => $package->id,
        'status'            => 'active',
        'price'             => 1500,
        'start_date'        => now(),
        'end_date'          => now()->addDays(30),
        'next_billing_date' => now()->addDays(30),
    ]);

    // Simulate the state checkAndSuspendOverdueAccounts() leaves behind.
    DB::connection('radius')->table('radcheck')->insert([
        ['username' => \App\Services\Radius\RadiusIdentity::username('susp.user'), 'attribute' => 'Cleartext-Password', 'op' => ':=', 'value' => 'oldpass'],
        ['username' => \App\Services\Radius\RadiusIdentity::username('susp.user'), 'attribute' => 'Auth-Type', 'op' => ':=', 'value' => 'Reject'],
    ]);

    radiusReactivationRun($subscription);

    $rows = radcheckRows('susp.user');

    // The suspension block is gone...
    expect($rows->where('attribute', 'Auth-Type')->where('value', 'Reject'))->toHaveCount(0)
        // ...the password row is present, updated, and singular (key fix: not clobbered)...
        ->and($rows->where('attribute', 'Cleartext-Password'))->toHaveCount(1)
        ->and($rows->firstWhere('attribute', 'Cleartext-Password')->value)->toBe('newpass')
        // ...bandwidth was provisioned from the package...
        ->and(DB::connection('radius')->table('radreply')
            ->where('username', \App\Services\Radius\RadiusIdentity::username('susp.user'))->where('attribute', 'WISPr-Bandwidth-Max-Up')->value('value'))->toBe('10000000')
        ->and(DB::connection('radius')->table('radreply')
            ->where('username', \App\Services\Radius\RadiusIdentity::username('susp.user'))->where('attribute', 'WISPr-Bandwidth-Max-Down')->value('value'))->toBe('20000000')
        // ...and the customer record agrees with the now-active subscription.
        ->and((bool) $customer->fresh()->is_active)->toBeTrue();

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// First-time activation (no prior reject) still provisions correctly.
// ---------------------------------------------------------------------------

test('first-time activation writes password and bandwidth without a prior reject', function () {
    Http::fake(['*mobilesync*' => Http::response(['success' => true], 200)]);

    ['tenant' => $tenant] = $this->createTenant('firstactivate');
    $tenant->setSmsProvider(SmsProviderFactory::MOBILESYNC);
    $tenant->setMobilesyncCredentials(['api_key' => 'K', 'sender_id' => 'ISP', 'client_id' => 'C']);

    tenancy()->initialize($tenant);

    $customer = Customer::create([
        'name'            => 'New Cust',
        'email'           => 'new@example.com',
        'phone'           => '254700111333',
        'address'         => 'Test Address',
        'city'            => 'Nairobi',
        'radius_username' => 'new.user',
        'radius_password' => 'firstpass',
        'is_active'       => true,
    ]);

    $package = Package::create([
        'name'           => 'Home 5',
        'price'          => 1000,
        'validity_days'  => 30,
        'upload_speed'   => 5,
        'download_speed' => 10,
    ]);

    $subscription = Subscription::create([
        'customer_id'       => $customer->id,
        'package_id'        => $package->id,
        'status'            => 'active',
        'price'             => 1000,
        'start_date'        => now(),
        'end_date'          => now()->addDays(30),
        'next_billing_date' => now()->addDays(30),
    ]);

    radiusReactivationRun($subscription);

    $rows = radcheckRows('new.user');

    expect($rows->where('attribute', 'Cleartext-Password'))->toHaveCount(1)
        ->and($rows->firstWhere('attribute', 'Cleartext-Password')->value)->toBe('firstpass')
        ->and($rows->where('attribute', 'Auth-Type')->where('value', 'Reject'))->toHaveCount(0);

    $this->destroyTenant($tenant);
});
