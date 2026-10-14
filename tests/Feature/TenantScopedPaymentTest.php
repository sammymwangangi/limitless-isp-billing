<?php

use App\Exceptions\DarajaNotConfiguredException;
use App\Models\Customer;
use App\Models\MpesaTransaction;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Subscription;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

/**
 * Build a pending subscription (with customer + package) in the current tenant DB.
 */
function makeSubscription(): Subscription
{
    $customer = Customer::create([
        'name'            => 'Test Customer',
        'email'           => 'cust' . uniqid() . '@example.com',
        'phone'           => '0700111222',
        'address'         => 'Test Address',
        'city'            => 'Nairobi',
        'radius_username' => 'ru' . uniqid(),
        'radius_password' => 'secret',
    ]);

    $package = Package::create([
        'name'          => 'Test Package',
        'price'         => 100,
        'validity_days' => 30,
    ]);

    return Subscription::create([
        'customer_id'       => $customer->id,
        'package_id'        => $package->id,
        'status'            => 'pending',
        'price'             => 100,
        'start_date'        => now(),
        'end_date'          => now()->addDays(30),
        'next_billing_date' => now()->addDays(30),
    ]);
}

// ---------------------------------------------------------------------------
// Fails loudly when the tenant has no Daraja credentials
// ---------------------------------------------------------------------------

test('payment fails loudly when tenant has no Daraja credentials', function () {
    ['tenant' => $tenant] = $this->createTenant('nocreds');

    tenancy()->initialize($tenant);
    $subscription = makeSubscription();

    expect(fn () => PaymentService::forTenant($tenant)->initiateMpesaPayment($subscription))
        ->toThrow(DarajaNotConfiguredException::class);

    $this->destroyTenant($tenant);
});

test('payment fails loudly when Daraja credentials are partially configured', function () {
    ['tenant' => $tenant] = $this->createTenant('partialcreds');

    // Missing passkey — must still fail, never fall back to global config.
    $tenant->setDarajaCredentials([
        'consumer_key'    => 'KEY',
        'consumer_secret' => 'SECRET',
        'shortcode'       => '174379',
    ]);

    tenancy()->initialize($tenant);
    $subscription = makeSubscription();

    expect(fn () => PaymentService::forTenant($tenant)->initiateMpesaPayment($subscription))
        ->toThrow(DarajaNotConfiguredException::class);

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Uses the tenant's own credentials, not global .env config
// ---------------------------------------------------------------------------

test('STK push uses the tenant Daraja credentials and not global config', function () {
    // Global config is deliberately different so a regression would be obvious.
    config()->set('services.mpesa.consumer_key', 'GLOBAL_KEY');
    config()->set('services.mpesa.consumer_secret', 'GLOBAL_SECRET');
    config()->set('services.mpesa.shortcode', '999999');

    Http::fake([
        '*oauth/v1/generate*' => Http::response(['access_token' => 'tok-A', 'expires_in' => 3599]),
        '*stkpush*' => Http::response([
            'MerchantRequestID' => 'MR-A',
            'CheckoutRequestID' => 'ws_CO_TENANTA',
            'ResponseCode'      => '0',
            'CustomerMessage'   => 'Success',
        ]),
    ]);

    ['tenant' => $tenant] = $this->createTenant('darajatenant');
    $tenant->setDarajaCredentials([
        'consumer_key'    => 'TENANT_A_KEY',
        'consumer_secret' => 'TENANT_A_SECRET',
        'shortcode'       => '174379',
        'passkey'         => 'TENANT_A_PASSKEY',
        'env'             => 'sandbox',
    ]);

    tenancy()->initialize($tenant);
    $subscription = makeSubscription();

    $result = PaymentService::forTenant($tenant)->initiateMpesaPayment($subscription);

    expect($result['success'])->toBeTrue();

    // OAuth token request used the TENANT's consumer key/secret.
    Http::assertSent(fn ($request) => str_contains($request->url(), 'oauth/v1/generate')
        && $request->hasHeader('Authorization', 'Basic ' . base64_encode('TENANT_A_KEY:TENANT_A_SECRET')));

    // STK push used the TENANT's shortcode, never the global 999999.
    Http::assertSent(fn ($request) => str_contains($request->url(), 'stkpush')
        && data_get($request->data(), 'BusinessShortCode') === '174379');

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Central registry links the CheckoutRequestID to the initiating tenant
// ---------------------------------------------------------------------------

test('initiating a payment registers the CheckoutRequestID to the tenant centrally', function () {
    Http::fake([
        '*oauth/v1/generate*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
        '*stkpush*' => Http::response([
            'MerchantRequestID' => 'MR-REG',
            'CheckoutRequestID' => 'ws_CO_REGISTRY',
            'ResponseCode'      => '0',
        ]),
    ]);

    ['tenant' => $tenant] = $this->createTenant('registrytenant');
    $tenant->setDarajaCredentials([
        'consumer_key'    => 'K',
        'consumer_secret' => 'S',
        'shortcode'       => '600100',
        'passkey'         => 'P',
    ]);

    tenancy()->initialize($tenant);
    $subscription = makeSubscription();

    PaymentService::forTenant($tenant)->initiateMpesaPayment($subscription);

    // The tenant-side payment exists...
    expect(Payment::where('transaction_id', 'ws_CO_REGISTRY')->exists())->toBeTrue();

    tenancy()->end();

    // ...and the central registry attributes it to this tenant + shortcode.
    $registry = MpesaTransaction::where('checkout_request_id', 'ws_CO_REGISTRY')->first();
    expect($registry)->not->toBeNull()
        ->and($registry->tenant_id)->toBe('registrytenant')
        ->and($registry->shortcode)->toBe('600100')
        ->and($registry->status)->toBe('pending');

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// forCurrentTenant() requires an active tenant context
// ---------------------------------------------------------------------------

test('forCurrentTenant throws when no tenant is initialized', function () {
    expect(fn () => PaymentService::forCurrentTenant())
        ->toThrow(RuntimeException::class);
});
