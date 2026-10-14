<?php

use App\Models\Customer;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Voucher;
use App\Services\Radius\RadiusProvisioner;
use App\Services\VoucherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

beforeEach(function () {
    config()->set('database.connections.radius', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
    DB::purge('radius');
    foreach (['radcheck', 'radreply'] as $table) {
        Schema::connection('radius')->create($table, function ($t) {
            $t->increments('id');
            $t->string('username');
            $t->string('attribute');
            $t->string('op', 2);
            $t->string('value');
        });
    }
    config()->set('hotspot', [
        'tenant' => 'portalhardware',
        'login_url' => 'http://192.168.90.1/login',
        'status_url' => 'http://192.168.90.1/status',
    ]);
    ['tenant' => $this->portalTenant] = $this->createTenant('portalhardware');
    $central = collect(config('tenancy.central_domains'))->first(fn ($host) => str_contains($host, '.') && ! filter_var($host, FILTER_VALIDATE_IP));
    $this->portalUrl = "http://portalhardware.{$central}";
    tenancy()->initialize($this->portalTenant);
    $package = Package::create(['name' => 'Wi-Fi test', 'price' => 0, 'download_speed' => 5, 'upload_speed' => 2, 'validity_days' => 1]);
    $this->voucher = app(VoucherService::class)->generateBatch($package, 1)->first();
    tenancy()->end();
});

afterEach(function () {
    $this->destroyTenant($this->portalTenant);
    DB::purge('radius');
});

test('voucher redemption requests fresh CHAP and posts only a digest to the configured router', function () {
    $this->post($this->portalUrl.'/portal/voucher', ['code' => $this->voucher->code, 'identifier' => 'test-phone'])
        ->assertRedirect($this->portalUrl.'/portal/connect');
    $this->get($this->portalUrl.'/portal/connect')->assertRedirect('http://192.168.90.1/login');

    $challenge = '00112233445566778899aabbccddeeff';
    $digest = md5(hex2bin('fa').$this->voucher->code.hex2bin($challenge));
    $response = $this->get($this->portalUrl.'/portal?'.http_build_query([
        'chap_id' => 'fa', 'chap_challenge' => $challenge,
        'link-login-only' => 'https://attacker.invalid/steal',
    ]));
    $response->assertOk()->assertSee('action="http://192.168.90.1/login"', false)
        ->assertSee('name="password" value="'.$digest.'"', false)
        ->assertDontSee('name="password" value="'.$this->voucher->code.'"', false)
        ->assertDontSee('attacker.invalid')
        ->assertHeader('Cache-Control', 'no-store, private');

    // Merely revisiting the portal after logout must not automatically log in.
    $this->get($this->portalUrl.'/portal?chap_id=fa&chap_challenge='.$challenge)
        ->assertOk()->assertDontSee('id="hotspot-login"', false)->assertSee('Connect to Wi-Fi');
});

test('unowned expired or cross-tenant grants cannot produce router credentials', function () {
    $this->get($this->portalUrl.'/portal/connect')->assertRedirect($this->portalUrl.'/portal');
    $this->withSession(['hotspot_grant' => ['tenant' => 'another', 'type' => 'voucher', 'id' => $this->voucher->id, 'expires' => now()->addMinute()->timestamp]])
        ->get($this->portalUrl.'/portal/connect')->assertRedirect($this->portalUrl.'/portal');
    $this->withSession(['hotspot_grant' => ['tenant' => 'portalhardware', 'type' => 'voucher', 'id' => $this->voucher->id, 'expires' => now()->subMinute()->timestamp]])
        ->get($this->portalUrl.'/portal/connect')->assertRedirect($this->portalUrl.'/portal');
});

test('router error stops automatic retry and invalid challenge is rejected', function () {
    $this->post($this->portalUrl.'/portal/voucher', ['code' => $this->voucher->code, 'identifier' => 'test-phone']);
    $this->get($this->portalUrl.'/portal/connect');
    $this->get($this->portalUrl.'/portal?chap_id=01&chap_challenge='.str_repeat('ab', 16).'&error=RADIUS%20unavailable')
        ->assertOk()->assertSee('Wi-Fi login failed: RADIUS unavailable')->assertDontSee('id="hotspot-login"', false);
    $this->getJson($this->portalUrl.'/portal?chap_id=invalid&chap_challenge=bad')->assertUnprocessable();
});

test('failed provisioning leaves a voucher unused and never issues a login grant', function () {
    $this->mock(RadiusProvisioner::class)->shouldReceive('setUser')->once()->andReturn(false);
    $this->from($this->portalUrl.'/portal')->post($this->portalUrl.'/portal/voucher', [
        'code' => $this->voucher->code, 'identifier' => 'test-phone',
    ])->assertRedirect($this->portalUrl.'/portal')->assertSessionHas('portal_error')->assertSessionMissing('hotspot_grant');
    tenancy()->initialize($this->portalTenant);
    expect(Voucher::find($this->voucher->id)->status)->toBe('unused');
});

test('paused portal rejects voucher and purchase requests on the server', function () {
    $this->portalTenant->setPortalSettings(['enabled' => false]);
    $this->post($this->portalUrl.'/portal/voucher', ['code' => $this->voucher->code, 'identifier' => 'test-phone'])->assertForbidden();
    $this->post($this->portalUrl.'/portal/checkout')->assertForbidden();
});

test('paid checkout waits for its own provisioning before allowing CHAP login and polling is retryable', function () {
    tenancy()->initialize($this->portalTenant);
    $customer = Customer::create([
        'name' => 'Portal test', 'email' => 'paid@example.test', 'phone' => '254700000001',
        'address' => 'Lab', 'city' => 'Nairobi', 'radius_username' => 'paid-test',
        'radius_password' => 'private-test-password', 'is_active' => true,
    ]);
    $subscription = Subscription::create([
        'customer_id' => $customer->id, 'package_id' => $this->voucher->package_id,
        'status' => 'active', 'price' => 10, 'start_date' => now(),
        'end_date' => now()->addDay(), 'next_billing_date' => now()->addDay(),
    ]);
    Payment::create([
        'customer_id' => $customer->id, 'subscription_id' => $subscription->id,
        'amount' => 10, 'payment_method' => 'mpesa', 'status' => 'completed',
        'transaction_id' => 'ws_PORTAL_PAID',
    ]);
    app(RadiusProvisioner::class)->setUser('paid-test', 'private-test-password', [
        'WISPr-Bandwidth-Max-Up' => 2000000, 'WISPr-Bandwidth-Max-Down' => 5000000,
    ]);
    tenancy()->end();

    $this->getJson($this->portalUrl.'/portal/payment/ws_PORTAL_PAID')->assertNotFound();
    $this->withSession(['portal_checkout_id' => 'ws_PORTAL_PAID'])
        ->getJson($this->portalUrl.'/portal/payment/ws_PORTAL_PAID')
        ->assertOk()->assertJson(['status' => 'provisioning', 'redirect_url' => null]);

    tenancy()->initialize($this->portalTenant);
    $subscription->update(['custom_attributes' => ['radius_provisioned_at' => now()->toIso8601String()]]);
    tenancy()->end();
    for ($i = 0; $i < 2; $i++) {
        $this->getJson($this->portalUrl.'/portal/payment/ws_PORTAL_PAID')
            ->assertOk()->assertJson(['status' => 'completed', 'redirect_url' => $this->portalUrl.'/portal/connect'])
            ->assertDontSee('private-test-password');
    }
    $this->get($this->portalUrl.'/portal/connect')->assertRedirect('http://192.168.90.1/login');
});

test('an expired paid package cannot reconnect and does not remain in provisioning', function () {
    tenancy()->initialize($this->portalTenant);
    $customer = Customer::create([
        'name' => 'Expired test', 'email' => 'expired@example.test', 'phone' => '254700000009',
        'address' => 'Lab', 'city' => 'Nairobi', 'radius_username' => 'expired-paid',
        'radius_password' => 'private-test-password', 'is_active' => true,
    ]);
    $subscription = Subscription::create([
        'customer_id' => $customer->id, 'package_id' => $this->voucher->package_id,
        'status' => 'active', 'price' => 1, 'start_date' => now()->subMinutes(5),
        'end_date' => now()->subSecond(), 'next_billing_date' => now()->subSecond(),
        'custom_attributes' => ['radius_provisioned_at' => now()->subMinutes(5)->toIso8601String()],
    ]);
    $payment = Payment::create([
        'customer_id' => $customer->id, 'subscription_id' => $subscription->id,
        'amount' => 1, 'payment_method' => 'mpesa', 'status' => 'completed',
        'transaction_id' => 'ws_PORTAL_EXPIRED',
    ]);
    tenancy()->end();
    $this->withSession(['portal_checkout_id' => 'ws_PORTAL_EXPIRED', 'hotspot_grant' => [
        'tenant' => 'portalhardware', 'type' => 'payment', 'id' => $payment->id,
        'expires' => now()->addMinutes(15)->timestamp,
    ]])->getJson($this->portalUrl.'/portal/payment/ws_PORTAL_EXPIRED')
        ->assertOk()->assertJson(['status' => 'expired', 'redirect_url' => null]);
    $this->get($this->portalUrl.'/portal/connect')->assertRedirect($this->portalUrl.'/portal');
    tenancy()->initialize($this->portalTenant);
    expect($subscription->fresh()->status)->toBe('expired')
        ->and($payment->fresh()->status)->toBe('completed');
});

test('returning customer can reconnect without a checkout session but wrong passwords and expired plans are denied', function () {
    tenancy()->initialize($this->portalTenant);
    $customer = Customer::create([
        'name' => 'Returning', 'email' => 'return@example.test', 'phone' => '254700000008',
        'address' => 'Lab', 'city' => 'Nairobi', 'radius_username' => 'returning-user',
        'radius_password' => 'return-password', 'is_active' => true,
    ]);
    $subscription = Subscription::create([
        'customer_id' => $customer->id, 'package_id' => $this->voucher->package_id,
        'status' => 'active', 'price' => 1, 'start_date' => now(),
        'end_date' => now()->addMinutes(5), 'next_billing_date' => now()->addDay(),
        'custom_attributes' => ['radius_provisioned_at' => now()->toIso8601String()],
    ]);
    Payment::create([
        'customer_id' => $customer->id, 'subscription_id' => $subscription->id,
        'amount' => 1, 'payment_method' => 'mpesa', 'status' => 'completed',
        'transaction_id' => 'ws_RETURNING',
    ]);
    app(RadiusProvisioner::class)->setUser('returning-user', 'return-password', [
        'WISPr-Bandwidth-Max-Up' => 2000000, 'WISPr-Bandwidth-Max-Down' => 5000000,
    ]);
    tenancy()->end();
    $this->post($this->portalUrl.'/portal/login', ['username' => 'returning-user', 'password' => 'wrong'])
        ->assertRedirect($this->portalUrl.'/portal')->assertSessionMissing('hotspot_grant');
    $this->post($this->portalUrl.'/portal/login', ['username' => 'returning-user', 'password' => 'return-password'])
        ->assertRedirect($this->portalUrl.'/portal/connect')->assertSessionHas('hotspot_grant');
    $this->get($this->portalUrl.'/portal/connect')->assertRedirect('http://192.168.90.1/login');
    tenancy()->initialize($this->portalTenant);
    expect($subscription->fresh()->end_date->timestamp)->toBe($subscription->end_date->timestamp);
    $subscription->update(['end_date' => now()->subSecond()]);
    tenancy()->end();
    $this->post($this->portalUrl.'/portal/login', ['username' => 'returning-user', 'password' => 'return-password'])
        ->assertRedirect($this->portalUrl.'/portal')->assertSessionHas('portal_error');
    $this->get($this->portalUrl.'/portal/connect')->assertRedirect($this->portalUrl.'/portal');
});
