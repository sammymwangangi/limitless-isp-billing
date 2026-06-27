<?php

use App\Events\SubscriptionActivated;
use App\Models\Customer;
use App\Models\MpesaTransaction;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

beforeEach(function () {
    // Isolate the controller's tenant-resolution behaviour from the activation
    // listener (which writes to the RADIUS DB + sends SMS). The controller itself
    // sets the subscription active before dispatching, so we still assert that.
    Event::fake([SubscriptionActivated::class]);
});

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

/**
 * Seed a pending mpesa Payment (with customer, package, subscription) inside the
 * given tenant's database. Optionally writes the central registry row that maps
 * the CheckoutRequestID to the tenant. Requires no trait — only an existing tenant.
 */
function seedPendingPayment(Tenant $tenant, string $checkoutId, bool $withRegistry = true): void
{
    tenancy()->initialize($tenant);

    $customer = Customer::create([
        'name'            => 'Customer ' . $tenant->id,
        'email'           => "cust@{$tenant->id}.com",
        'phone'           => '0700111222',
        'address'         => 'Addr',
        'city'            => 'Nairobi',
        'radius_username' => 'ru_' . $tenant->id,
        'radius_password' => 'secret',
    ]);

    $package = Package::create([
        'name'          => 'Pkg',
        'price'         => 100,
        'validity_days' => 30,
    ]);

    $subscription = Subscription::create([
        'customer_id'       => $customer->id,
        'package_id'        => $package->id,
        'status'            => 'pending',
        'price'             => 100,
        'start_date'        => now(),
        'end_date'          => now()->addDays(30),
        'next_billing_date' => now()->addDays(30),
    ]);

    Payment::create([
        'customer_id'     => $customer->id,
        'subscription_id' => $subscription->id,
        'amount'          => 100,
        'payment_method'  => 'mpesa',
        'transaction_id'  => $checkoutId,
        'status'          => 'pending',
        'payment_details' => [],
    ]);

    tenancy()->end();

    if ($withRegistry) {
        MpesaTransaction::create([
            'checkout_request_id' => $checkoutId,
            'merchant_request_id' => 'MR-' . $tenant->id,
            'tenant_id'           => $tenant->id,
            'shortcode'           => '600' . substr(md5($tenant->id), 0, 3),
            'amount'              => 100,
            'phone'               => '254700111222',
            'status'              => 'pending',
        ]);
    }
}

function callbackPayload(string $checkoutId, int $resultCode = 0): array
{
    return [
        'Body' => [
            'stkCallback' => [
                'MerchantRequestID' => 'MR',
                'CheckoutRequestID' => $checkoutId,
                'ResultCode'        => $resultCode,
                'ResultDesc'        => $resultCode === 0 ? 'Success' : 'Failed',
            ],
        ],
    ];
}

// ---------------------------------------------------------------------------
// Happy path: callback settles the correct tenant's payment
// ---------------------------------------------------------------------------

test('callback resolves the tenant from the registry and completes the payment', function () {
    ['tenant' => $tenant] = $this->createTenant('payerco');
    seedPendingPayment($tenant, 'ws_CO_PAYER');

    $this->postJson('/api/mpesa/callback', callbackPayload('ws_CO_PAYER', 0))
        ->assertOk();

    tenancy()->initialize($tenant);
    $payment = Payment::where('transaction_id', 'ws_CO_PAYER')->first();
    expect($payment->status)->toBe('completed')
        ->and($payment->subscription->status)->toBe('active');
    tenancy()->end();

    expect(MpesaTransaction::where('checkout_request_id', 'ws_CO_PAYER')->first()->status)
        ->toBe('completed');

    Event::assertDispatched(SubscriptionActivated::class);

    $this->destroyTenant($tenant);
});

test('a failed result code marks the payment failed and does not activate', function () {
    ['tenant' => $tenant] = $this->createTenant('failco');
    seedPendingPayment($tenant, 'ws_CO_FAIL');

    $this->postJson('/api/mpesa/callback', callbackPayload('ws_CO_FAIL', 1032))
        ->assertOk();

    tenancy()->initialize($tenant);
    $payment = Payment::where('transaction_id', 'ws_CO_FAIL')->first();
    expect($payment->status)->toBe('failed')
        ->and($payment->subscription->status)->toBe('pending');
    tenancy()->end();

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Cross-tenant isolation
// ---------------------------------------------------------------------------

test('a callback only ever settles the tenant it is registered to', function () {
    ['tenant' => $tenantA] = $this->createTenant('tenanta');
    ['tenant' => $tenantB] = $this->createTenant('tenantb');
    seedPendingPayment($tenantA, 'ws_CO_A');
    seedPendingPayment($tenantB, 'ws_CO_B');

    // Settle tenant A's transaction only.
    $this->postJson('/api/mpesa/callback', callbackPayload('ws_CO_A', 0))->assertOk();

    tenancy()->initialize($tenantA);
    expect(Payment::where('transaction_id', 'ws_CO_A')->first()->status)->toBe('completed');
    tenancy()->end();

    // Tenant B is completely untouched.
    tenancy()->initialize($tenantB);
    $bPayment = Payment::where('transaction_id', 'ws_CO_B')->first();
    expect($bPayment->status)->toBe('pending')
        ->and($bPayment->subscription->status)->toBe('pending');
    tenancy()->end();

    $this->destroyTenant($tenantA);
    $this->destroyTenant($tenantB);
});

test('a CheckoutRequestID registered to tenant A cannot settle a colliding payment in tenant B', function () {
    // Registry maps ws_CO_X → tenant A, but tenant A has NO such payment.
    ['tenant' => $tenantA] = $this->createTenant('isolatea');
    MpesaTransaction::create([
        'checkout_request_id' => 'ws_CO_X',
        'tenant_id'           => $tenantA->id,
        'shortcode'           => '600111',
        'amount'              => 100,
        'status'              => 'pending',
    ]);

    // Tenant B holds a colliding payment with the same id but NO registry row.
    ['tenant' => $tenantB] = $this->createTenant('isolateb');
    seedPendingPayment($tenantB, 'ws_CO_X', withRegistry: false);

    // Callback for ws_CO_X resolves to tenant A, finds no payment there, aborts.
    $this->postJson('/api/mpesa/callback', callbackPayload('ws_CO_X', 0))
        ->assertStatus(404);

    // Tenant B's colliding payment is never touched.
    tenancy()->initialize($tenantB);
    expect(Payment::where('transaction_id', 'ws_CO_X')->first()->status)->toBe('pending');
    tenancy()->end();

    $this->destroyTenant($tenantA);
    $this->destroyTenant($tenantB);
});

test('callback for an unknown CheckoutRequestID is rejected', function () {
    $this->postJson('/api/mpesa/callback', callbackPayload('ws_CO_GHOST', 0))
        ->assertStatus(404);
});
