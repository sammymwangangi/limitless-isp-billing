<?php

use App\Events\SubscriptionActivated;
use App\Models\Customer;
use App\Models\MpesaTransaction;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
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
        'name' => 'Customer '.$tenant->id,
        'email' => "cust@{$tenant->id}.com",
        'phone' => '0700111222',
        'address' => 'Addr',
        'city' => 'Nairobi',
        'radius_username' => 'ru_'.$tenant->id,
        'radius_password' => 'secret',
    ]);

    $package = Package::create([
        'name' => 'Pkg',
        'price' => 100,
        'validity_days' => 30,
    ]);

    $subscription = Subscription::create([
        'customer_id' => $customer->id,
        'package_id' => $package->id,
        'status' => 'pending',
        'price' => 100,
        'start_date' => now(),
        'end_date' => now()->addDays(30),
        'next_billing_date' => now()->addDays(30),
    ]);

    Payment::create([
        'customer_id' => $customer->id,
        'subscription_id' => $subscription->id,
        'amount' => 100,
        'payment_method' => 'mpesa',
        'transaction_id' => $checkoutId,
        'status' => 'pending',
        'payment_details' => [],
    ]);

    tenancy()->end();

    if ($withRegistry) {
        MpesaTransaction::create([
            'checkout_request_id' => $checkoutId,
            'merchant_request_id' => 'MR-'.$tenant->id,
            'tenant_id' => $tenant->id,
            'shortcode' => '600'.substr(md5($tenant->id), 0, 3),
            'amount' => 100,
            'phone' => '254700111222',
            'status' => 'pending',
        ]);
    }
}

function callbackPayload(string $checkoutId, int $resultCode = 0): array
{
    $payload = [
        'Body' => [
            'stkCallback' => [
                'MerchantRequestID' => 'MR',
                'CheckoutRequestID' => $checkoutId,
                'ResultCode' => $resultCode,
                'ResultDesc' => $resultCode === 0 ? 'Success' : 'Failed',
            ],
        ],
    ];

    if ($resultCode === 0) {
        $payload['Body']['stkCallback']['CallbackMetadata'] = ['Item' => [
            ['Name' => 'Amount', 'Value' => 100],
            ['Name' => 'MpesaReceiptNumber', 'Value' => 'RECEIPT-'.$checkoutId],
        ]];
    }

    return $payload;
}

function configureQueryGateway(Tenant $tenant, string $checkoutId, array $reply): void
{
    $registry = MpesaTransaction::where('checkout_request_id', $checkoutId)->firstOrFail();
    $tenant->setDarajaCredentials(['consumer_key' => 'test', 'consumer_secret' => 'test',
        'shortcode' => $registry->shortcode, 'passkey' => 'test', 'env' => 'sandbox']);
    Http::preventStrayRequests();
    Http::fake([
        '*/oauth/*' => Http::response(['access_token' => 'test-token']),
        '*/mpesa/stkpushquery/*' => Http::response($reply),
    ]);
}

test('a missed callback is recovered by the scheduled query and late callbacks cannot extend it again', function () {
    ['tenant' => $tenant] = $this->createTenant('queryrecover');
    seedPendingPayment($tenant, 'ws_CO_RECOVER');
    configureQueryGateway($tenant, 'ws_CO_RECOVER', ['ResponseCode' => '0', 'ResultCode' => '0']);
    MpesaTransaction::where('checkout_request_id', 'ws_CO_RECOVER')->update(['created_at' => now()->subMinutes(3)]);

    $this->artisan('payments:reconcile-mpesa', ['--tenant' => $tenant->id])->assertSuccessful();
    tenancy()->initialize($tenant);
    $payment = Payment::where('transaction_id', 'ws_CO_RECOVER')->firstOrFail();
    $expiry = $payment->subscription->end_date;
    expect($payment->status)->toBe('completed')
        ->and($payment->payment_details['status_check']['ResultCode'])->toBe('0')
        ->and($payment->payment_details)->not->toHaveKey('callback_data')
        ->and($payment->subscription->status)->toBe('active');
    expect(PaymentService::forTenant($tenant)->checkPaymentStatus($payment)['status'])->toBe('completed');
    tenancy()->end();
    Http::assertSentCount(2);
    $this->travel(1)->hours();
    $this->postJson('/api/mpesa/callback', callbackPayload('ws_CO_RECOVER'))->assertOk();
    tenancy()->initialize($tenant);
    expect(Payment::where('transaction_id', 'ws_CO_RECOVER')->first()->subscription->end_date->equalTo($expiry))->toBeTrue();
    tenancy()->end();
    expect(MpesaTransaction::where('checkout_request_id', 'ws_CO_RECOVER')->value('status'))->toBe('completed');
    Event::assertDispatchedTimes(SubscriptionActivated::class, 1);
    $this->destroyTenant($tenant);
});

test('uncertain gateway replies leave the payment pending without activating service', function (array $reply) {
    ['tenant' => $tenant] = $this->createTenant('querypending');
    seedPendingPayment($tenant, 'ws_CO_PENDING');
    configureQueryGateway($tenant, 'ws_CO_PENDING', $reply);
    tenancy()->initialize($tenant);
    $payment = Payment::where('transaction_id', 'ws_CO_PENDING')->firstOrFail();
    $before = $payment->subscription->end_date;
    $result = PaymentService::forTenant($tenant)->checkPaymentStatus($payment);
    expect($result['success'])->toBeFalse()
        ->and($payment->fresh()->status)->toBe('pending')
        ->and($payment->subscription->fresh()->end_date->equalTo($before))->toBeTrue();
    tenancy()->end();
    Event::assertNotDispatched(SubscriptionActivated::class);
    $this->destroyTenant($tenant);
})->with([
    'missing result' => [['ResponseCode' => '0']],
    'gateway error' => [['errorCode' => '500.001.1001']],
    'false is not success' => [['ResponseCode' => '0', 'ResultCode' => false]],
    'non-success' => [['ResponseCode' => '0', 'ResultCode' => '1037']],
    'different checkout' => [['ResponseCode' => '0', 'ResultCode' => '0', 'CheckoutRequestID' => 'other']],
]);

test('reconciliation rejects registry amount mismatches before querying the gateway', function () {
    ['tenant' => $tenant] = $this->createTenant('queryamount');
    seedPendingPayment($tenant, 'ws_CO_QUERY_AMOUNT');
    configureQueryGateway($tenant, 'ws_CO_QUERY_AMOUNT', ['ResponseCode' => '0', 'ResultCode' => '0']);
    MpesaTransaction::where('checkout_request_id', 'ws_CO_QUERY_AMOUNT')->update(['amount' => 1]);
    tenancy()->initialize($tenant);
    $payment = Payment::where('transaction_id', 'ws_CO_QUERY_AMOUNT')->firstOrFail();
    expect(PaymentService::forTenant($tenant)->checkPaymentStatus($payment)['success'])->toBeFalse()
        ->and($payment->fresh()->status)->toBe('pending');
    tenancy()->end();
    Http::assertNothingSent();
    Event::assertNotDispatched(SubscriptionActivated::class);
    $this->destroyTenant($tenant);
});

test('reconciliation refuses a service bound to another tenant', function () {
    ['tenant' => $a] = $this->createTenant('querya');
    ['tenant' => $b] = $this->createTenant('queryb');
    seedPendingPayment($a, 'ws_CO_QUERY_A');
    seedPendingPayment($b, 'ws_CO_QUERY_B');
    configureQueryGateway($b, 'ws_CO_QUERY_B', ['ResponseCode' => '0', 'ResultCode' => '0']);
    tenancy()->initialize($a);
    $payment = Payment::where('transaction_id', 'ws_CO_QUERY_A')->firstOrFail();
    expect(PaymentService::forTenant($b)->checkPaymentStatus($payment)['success'])->toBeFalse();
    tenancy()->end();
    Http::assertNothingSent();
    Event::assertNotDispatched(SubscriptionActivated::class);
    $this->destroyTenant($a);
    $this->destroyTenant($b);
});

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

test('a successful callback is idempotent and cannot reset an active subscription expiry', function () {
    ['tenant' => $tenant] = $this->createTenant('callbackonce');
    seedPendingPayment($tenant, 'ws_CO_ONCE');

    $this->postJson('/api/mpesa/callback', callbackPayload('ws_CO_ONCE'))->assertOk();

    tenancy()->initialize($tenant);
    $firstExpiry = Payment::where('transaction_id', 'ws_CO_ONCE')->first()->subscription->end_date;
    tenancy()->end();

    $this->travel(2)->days();
    $this->postJson('/api/mpesa/callback', callbackPayload('ws_CO_ONCE'))->assertOk();

    tenancy()->initialize($tenant);
    $payment = Payment::where('transaction_id', 'ws_CO_ONCE')->first();
    expect($payment->status)->toBe('completed')
        ->and($payment->subscription->end_date->equalTo($firstExpiry))->toBeTrue();
    tenancy()->end();

    Event::assertDispatchedTimes(SubscriptionActivated::class, 1);
    $this->destroyTenant($tenant);
});

test('a successful callback with a mismatched amount is rejected without activating service', function () {
    ['tenant' => $tenant] = $this->createTenant('callbackamount');
    seedPendingPayment($tenant, 'ws_CO_AMOUNT');
    $payload = callbackPayload('ws_CO_AMOUNT');
    $payload['Body']['stkCallback']['CallbackMetadata']['Item'][0]['Value'] = 1;

    $this->postJson('/api/mpesa/callback', $payload)->assertStatus(422);

    tenancy()->initialize($tenant);
    $payment = Payment::where('transaction_id', 'ws_CO_AMOUNT')->first();
    expect($payment->status)->toBe('pending')
        ->and($payment->subscription->status)->toBe('pending');
    tenancy()->end();
    Event::assertNotDispatched(SubscriptionActivated::class);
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
        'tenant_id' => $tenantA->id,
        'shortcode' => '600111',
        'amount' => 100,
        'status' => 'pending',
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
