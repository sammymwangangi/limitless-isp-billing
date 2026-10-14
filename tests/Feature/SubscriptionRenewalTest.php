<?php

use App\Events\SubscriptionActivated;
use App\Models\Customer;
use App\Models\MpesaTransaction;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Billing\SubscriptionRenewalService;
use App\Services\Sms\SmsProviderFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

// ---------------------------------------------------------------------------
// Helpers (unique names so they never collide with other test files)
// ---------------------------------------------------------------------------

/**
 * Seed a subscription (with its own customer + package) in the current tenant.
 */
function renewalSeedSub(array $overrides = []): Subscription
{
    $customer = Customer::create([
        'name'            => 'Renew Customer',
        'email'           => 'renew' . uniqid() . '@example.com',
        'phone'           => '254700111222',
        'address'         => 'Test Address',
        'city'            => 'Nairobi',
        'radius_username' => 'ru' . uniqid(),
        'radius_password' => 'secret',
    ]);

    $package = Package::create([
        'name'          => 'Renew Package',
        'price'         => 1500,
        'validity_days' => 30,
    ]);

    return Subscription::create(array_merge([
        'customer_id'       => $customer->id,
        'package_id'        => $package->id,
        'status'            => 'active',
        'price'             => 1500,
        'start_date'        => now()->subDays(30),
        'end_date'          => now()->subDay(),
        'next_billing_date' => now()->subDay(),
    ], $overrides));
}

function renewalConfigureSms(Tenant $tenant): void
{
    $tenant->setSmsProvider(SmsProviderFactory::MOBILESYNC);
    $tenant->setMobilesyncCredentials([
        'api_key'   => 'TEST_KEY',
        'sender_id' => 'TESTISP',
        'client_id' => 'TEST_CID',
    ]);
}

function renewalConfigureDaraja(Tenant $tenant): void
{
    $tenant->setDarajaCredentials([
        'consumer_key'    => 'TEST_KEY',
        'consumer_secret' => 'TEST_SECRET',
        'shortcode'       => '174379',
        'passkey'         => 'TEST_PASSKEY',
        'env'             => 'sandbox',
    ]);
}

// ---------------------------------------------------------------------------
// Reminders
// ---------------------------------------------------------------------------

test('sends a renewal reminder for a subscription due within the reminder window', function () {
    Http::fake(['*mobilesync*' => Http::response(['success' => true], 200)]);

    ['tenant' => $tenant] = $this->createTenant('rmndwin');
    renewalConfigureSms($tenant);

    tenancy()->initialize($tenant);
    $sub = renewalSeedSub([
        'status'            => 'active',
        'next_billing_date' => now()->addDays(2),
    ]);

    app(SubscriptionRenewalService::class)->process();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'mobilesync'));

    // Reminder never changes status, and it records the cycle it fired for.
    expect($sub->fresh()->status)->toBe('active')
        ->and(data_get($sub->fresh()->custom_attributes, 'renewal_reminder_for'))
        ->toBe(now()->addDays(2)->toDateString());

    $this->destroyTenant($tenant);
});

test('does not send a second reminder in the same billing cycle', function () {
    Http::fake(['*mobilesync*' => Http::response(['success' => true], 200)]);

    ['tenant' => $tenant] = $this->createTenant('rmnddedupe');
    renewalConfigureSms($tenant);

    tenancy()->initialize($tenant);
    renewalSeedSub([
        'status'            => 'active',
        'next_billing_date' => now()->addDays(2),
    ]);

    app(SubscriptionRenewalService::class)->process();
    app(SubscriptionRenewalService::class)->process();

    Http::assertSentCount(1);

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Manual renewal (default path)
// ---------------------------------------------------------------------------

test('a due subscription without auto-renew is flipped to pending_payment and notified', function () {
    Http::fake(['*mobilesync*' => Http::response(['success' => true], 200)]);

    ['tenant' => $tenant] = $this->createTenant('manualrenew');
    renewalConfigureSms($tenant);

    tenancy()->initialize($tenant);
    $sub = renewalSeedSub([
        'status'            => 'active',
        'auto_renew'        => false,
        'next_billing_date' => now()->subDay(),
    ]);

    app(SubscriptionRenewalService::class)->process();

    expect($sub->fresh()->status)->toBe('pending_payment');
    Http::assertSent(fn ($request) => str_contains($request->url(), 'mobilesync'));

    $this->destroyTenant($tenant);
});

test('a subscription already pending payment is left untouched', function () {
    Http::fake(['*mobilesync*' => Http::response(['success' => true], 200)]);

    ['tenant' => $tenant] = $this->createTenant('idempotentrenew');
    renewalConfigureSms($tenant);

    tenancy()->initialize($tenant);
    $sub = renewalSeedSub([
        'status'            => 'pending_payment',
        'next_billing_date' => now()->subDay(),
    ]);

    app(SubscriptionRenewalService::class)->process();

    Http::assertNothingSent();
    expect($sub->fresh()->status)->toBe('pending_payment');

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Auto-pay path
// ---------------------------------------------------------------------------

test('a due subscription with auto-renew triggers an STK push on the tenant account', function () {
    Http::fake([
        '*oauth/v1/generate*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
        '*stkpush*'           => Http::response([
            'MerchantRequestID' => 'MR-AUTO',
            'CheckoutRequestID' => 'ws_CO_AUTO',
            'ResponseCode'      => '0',
        ]),
    ]);

    ['tenant' => $tenant] = $this->createTenant('autopay');
    renewalConfigureDaraja($tenant);

    tenancy()->initialize($tenant);
    $sub = renewalSeedSub([
        'status'            => 'active',
        'auto_renew'        => true,
        'next_billing_date' => now()->subDay(),
    ]);

    app(SubscriptionRenewalService::class)->process();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'stkpush'));

    expect($sub->fresh()->status)->toBe('pending_payment')
        ->and(Payment::where('transaction_id', 'ws_CO_AUTO')->exists())->toBeTrue();

    tenancy()->end();

    // The central registry attributes the in-flight charge to this tenant.
    expect(
        MpesaTransaction::where('checkout_request_id', 'ws_CO_AUTO')
            ->where('tenant_id', 'autopay')
            ->exists()
    )->toBeTrue();

    $this->destroyTenant($tenant);
});

test('auto-renew falls back to the manual path when Daraja is not configured', function () {
    Http::fake(); // guard against any stray real request

    ['tenant' => $tenant] = $this->createTenant('autofallback');
    // Deliberately no Daraja and no SMS credentials configured.

    tenancy()->initialize($tenant);
    $sub = renewalSeedSub([
        'status'            => 'active',
        'auto_renew'        => true,
        'next_billing_date' => now()->subDay(),
    ]);

    app(SubscriptionRenewalService::class)->process();

    // STK could not start, so it is parked for manual payment instead.
    expect($sub->fresh()->status)->toBe('pending_payment');
    Http::assertNothingSent();

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Command: per-tenant iteration + isolation
// ---------------------------------------------------------------------------

test('the command processes only the targeted tenant and leaves others alone', function () {
    ['tenant' => $tenantA] = $this->createTenant('cmdrenewa');
    ['tenant' => $tenantB] = $this->createTenant('cmdrenewb');

    tenancy()->initialize($tenantA);
    $subA = renewalSeedSub(['status' => 'active', 'next_billing_date' => now()->subDay()]);
    tenancy()->end();

    tenancy()->initialize($tenantB);
    $subB = renewalSeedSub(['status' => 'active', 'next_billing_date' => now()->subDay()]);
    tenancy()->end();

    $this->artisan('subscriptions:process-renewals', ['--tenant' => 'cmdrenewa'])
        ->assertSuccessful();

    tenancy()->initialize($tenantA);
    expect(Subscription::find($subA->id)->status)->toBe('pending_payment');
    tenancy()->end();

    tenancy()->initialize($tenantB);
    expect(Subscription::find($subB->id)->status)->toBe('active');
    tenancy()->end();

    $this->destroyTenant($tenantA);
    $this->destroyTenant($tenantB);
});

// ---------------------------------------------------------------------------
// Loop closure: a completed payment advances the billing date
// ---------------------------------------------------------------------------

test('a completed M-Pesa callback advances next_billing_date for the next cycle', function () {
    Event::fake([SubscriptionActivated::class]); // isolate from RADIUS/SMS side effects

    ['tenant' => $tenant] = $this->createTenant('loopclose');

    tenancy()->initialize($tenant);
    $customer = Customer::create([
        'name'            => 'Loop Customer',
        'email'           => 'loop@example.com',
        'phone'           => '254700111222',
        'address'         => 'Addr',
        'city'            => 'Nairobi',
        'radius_username' => 'loopru',
        'radius_password' => 'secret',
    ]);
    $package = Package::create(['name' => 'Loop Pkg', 'price' => 100, 'validity_days' => 30]);
    $sub = Subscription::create([
        'customer_id'       => $customer->id,
        'package_id'        => $package->id,
        'status'            => 'pending',
        'price'             => 100,
        'start_date'        => now()->subDays(30),
        'end_date'          => now()->subDay(),
        'next_billing_date' => now()->subDay(),
    ]);
    Payment::create([
        'customer_id'     => $customer->id,
        'subscription_id' => $sub->id,
        'amount'          => 100,
        'payment_method'  => 'mpesa',
        'transaction_id'  => 'ws_CO_LOOP',
        'status'          => 'pending',
        'payment_details' => [],
    ]);
    tenancy()->end();

    MpesaTransaction::create([
        'checkout_request_id' => 'ws_CO_LOOP',
        'merchant_request_id' => 'MR-LOOP',
        'tenant_id'           => $tenant->id,
        'shortcode'           => '174379',
        'amount'              => 100,
        'phone'               => '254700111222',
        'status'              => 'pending',
    ]);

    $this->postJson('/api/mpesa/callback', [
        'Body' => ['stkCallback' => [
            'MerchantRequestID' => 'MR-LOOP',
            'CheckoutRequestID' => 'ws_CO_LOOP',
            'ResultCode'        => 0,
            'ResultDesc'        => 'Success',
        ]],
    ])->assertOk();

    tenancy()->initialize($tenant);
    $fresh = Subscription::find($sub->id);
    expect($fresh->status)->toBe('active')
        ->and($fresh->next_billing_date->isFuture())->toBeTrue()
        ->and($fresh->last_billing_date)->not->toBeNull();
    tenancy()->end();

    $this->destroyTenant($tenant);
});
