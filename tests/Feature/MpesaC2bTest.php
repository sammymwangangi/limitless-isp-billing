<?php

use App\Events\SubscriptionActivated;
use App\Models\Customer;
use App\Models\MpesaC2bTransaction;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

beforeEach(function () {
    // Isolate from the queued RADIUS/SMS provisioning; assert the state the
    // controller/service set before dispatching.
    Event::fake([SubscriptionActivated::class]);
});

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

function c2bTenant(string $slug, string $shortcode): Tenant
{
    ['tenant' => $tenant] = test()->createTenant($slug);
    $tenant->setDarajaCredentials([
        'consumer_key'    => 'K',
        'consumer_secret' => 'S',
        'shortcode'       => $shortcode,
        'passkey'         => 'P',
        'env'             => 'sandbox',
    ]);

    return $tenant;
}

function c2bSeedCustomer(string $radiusUser, string $phone, string $subStatus = 'pending_payment', float $price = 1000): Subscription
{
    $customer = Customer::create([
        'name'            => 'C2B Cust',
        'email'           => $radiusUser . '@example.com',
        'phone'           => $phone,
        'address'         => 'Addr',
        'city'            => 'Nairobi',
        'radius_username' => $radiusUser,
        'radius_password' => 'secret',
        'is_active'       => $subStatus === 'active',
    ]);
    $package = Package::create(['name' => 'C2B Pkg', 'price' => $price, 'validity_days' => 30]);

    return Subscription::create([
        'customer_id'       => $customer->id,
        'package_id'        => $package->id,
        'status'            => $subStatus,
        'price'             => $price,
        'start_date'        => now()->subDays(30),
        'end_date'          => now()->subDay(),
        'next_billing_date' => now()->subDay(),
    ]);
}

function c2bPayload(array $overrides = []): array
{
    return array_merge([
        'TransactionType'   => 'Pay Bill',
        'TransID'           => 'RKT' . uniqid(),
        'TransTime'         => '20260706120000',
        'TransAmount'       => '1000',
        'BusinessShortCode' => '600100',
        'BillRefNumber'     => 'john',
        'MSISDN'            => '254712345678',
        'FirstName'         => 'John',
    ], $overrides);
}

// ---------------------------------------------------------------------------
// Validation
// ---------------------------------------------------------------------------

test('validation accepts a known shortcode and rejects an unknown one', function () {
    $tenant = c2bTenant('c2bval', '600100');

    $this->postJson('/api/mpesa/c2b/validation', ['BusinessShortCode' => '600100'])
        ->assertOk()->assertJson(['ResultCode' => 0]);

    $this->postJson('/api/mpesa/c2b/validation', ['BusinessShortCode' => '999999'])
        ->assertOk()->assertJson(['ResultCode' => 'C2B00011']);

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Confirmation — matched, settles and activates
// ---------------------------------------------------------------------------

test('a confirmation matched by account number settles and activates the subscription', function () {
    $tenant = c2bTenant('c2bmatch', '600100');

    tenancy()->initialize($tenant);
    $sub = c2bSeedCustomer('john', '0712345678', 'pending_payment', 1000);
    tenancy()->end();

    $payload = c2bPayload(['TransID' => 'RKT_MATCH', 'BillRefNumber' => 'john', 'TransAmount' => '1000']);

    $this->postJson('/api/mpesa/c2b/confirmation', $payload)
        ->assertOk()->assertJson(['ResultCode' => 0]);

    // Central ledger records it as matched to the tenant.
    $record = MpesaC2bTransaction::where('trans_id', 'RKT_MATCH')->first();
    expect($record)->not->toBeNull()
        ->and($record->tenant_id)->toBe('c2bmatch')
        ->and($record->matched)->toBeTrue();

    // Tenant-side payment + activation.
    tenancy()->initialize($tenant);
    $payment = Payment::where('transaction_id', 'RKT_MATCH')->first();
    expect($payment)->not->toBeNull()
        ->and($payment->payment_method)->toBe('mpesa_c2b')
        ->and($payment->status)->toBe('completed');

    $fresh = Subscription::find($sub->id);
    expect($fresh->status)->toBe('active')
        ->and($fresh->next_billing_date->isFuture())->toBeTrue();
    tenancy()->end();

    Event::assertDispatched(SubscriptionActivated::class);

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Confirmation — idempotent on the receipt
// ---------------------------------------------------------------------------

test('a repeated confirmation does not double-credit', function () {
    $tenant = c2bTenant('c2bidem', '600100');

    tenancy()->initialize($tenant);
    c2bSeedCustomer('jane', '0712345000', 'pending_payment', 1000);
    tenancy()->end();

    $payload = c2bPayload(['TransID' => 'RKT_DUP', 'BillRefNumber' => 'jane']);

    $this->postJson('/api/mpesa/c2b/confirmation', $payload)->assertOk();
    $this->postJson('/api/mpesa/c2b/confirmation', $payload)->assertOk();

    tenancy()->initialize($tenant);
    expect(Payment::where('transaction_id', 'RKT_DUP')->count())->toBe(1);
    tenancy()->end();

    expect(MpesaC2bTransaction::where('trans_id', 'RKT_DUP')->count())->toBe(1);

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Confirmation — unmatched still recorded centrally, no tenant payment
// ---------------------------------------------------------------------------

test('an unmatched confirmation is recorded centrally but creates no tenant payment', function () {
    $tenant = c2bTenant('c2bunmatched', '600100');

    tenancy()->initialize($tenant);
    c2bSeedCustomer('realuser', '0712340000', 'pending_payment', 1000);
    tenancy()->end();

    $payload = c2bPayload(['TransID' => 'RKT_MISS', 'BillRefNumber' => 'ghost-account', 'MSISDN' => '254799999999']);

    $this->postJson('/api/mpesa/c2b/confirmation', $payload)->assertOk();

    $record = MpesaC2bTransaction::where('trans_id', 'RKT_MISS')->first();
    expect($record)->not->toBeNull()
        ->and($record->matched)->toBeFalse()
        ->and($record->tenant_id)->toBe('c2bunmatched');

    tenancy()->initialize($tenant);
    expect(Payment::where('transaction_id', 'RKT_MISS')->exists())->toBeFalse();
    tenancy()->end();

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Confirmation — unknown shortcode: recorded centrally, no tenant
// ---------------------------------------------------------------------------

test('a confirmation for an unknown shortcode is acked and recorded without a tenant', function () {
    $payload = c2bPayload(['TransID' => 'RKT_NOTENANT', 'BusinessShortCode' => '123456']);

    $this->postJson('/api/mpesa/c2b/confirmation', $payload)
        ->assertOk()->assertJson(['ResultCode' => 0]);

    $record = MpesaC2bTransaction::where('trans_id', 'RKT_NOTENANT')->first();
    expect($record)->not->toBeNull()
        ->and($record->tenant_id)->toBeNull()
        ->and($record->matched)->toBeFalse();
});
