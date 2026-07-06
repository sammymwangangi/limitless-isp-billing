<?php

use App\Events\SubscriptionActivated;
use App\Models\Customer;
use App\Models\MpesaC2bTransaction;
use App\Models\Package;
use App\Models\Subscription;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

beforeEach(function () {
    Event::fake([SubscriptionActivated::class]);
});

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

/**
 * Reproduce an orphaned C2B payment: recorded centrally, unmatched (the payer
 * typed the wrong account number), waiting for an admin to reconcile it.
 */
function seedUnmatchedC2b(string $tenantId, string $transId, float $amount = 1000): MpesaC2bTransaction
{
    return MpesaC2bTransaction::create([
        'trans_id'  => $transId,
        'tenant_id' => $tenantId,
        'shortcode' => '600100',
        'bill_ref'  => 'wrong-account',
        'msisdn'    => '254712345678',
        'amount'    => $amount,
        'matched'   => false,
        'raw'       => [
            'TransID'       => $transId,
            'TransAmount'   => (string) $amount,
            'BillRefNumber' => 'wrong-account',
            'MSISDN'        => '254712345678',
        ],
    ]);
}

test('manually settling an unmatched payment records it and activates the subscription', function () {
    ['tenant' => $tenant] = $this->createTenant('reconsettle');

    tenancy()->initialize($tenant);
    $customer = Customer::create([
        'name' => 'Real Cust', 'email' => 'real@example.com', 'phone' => '0712345678',
        'address' => 'Addr', 'city' => 'Nairobi',
        'radius_username' => 'real.user', 'radius_password' => 'secret', 'is_active' => false,
    ]);
    $package = Package::create(['name' => 'Pkg', 'price' => 1000, 'validity_days' => 30]);
    $sub = Subscription::create([
        'customer_id' => $customer->id, 'package_id' => $package->id,
        'status' => 'suspended', 'price' => 1000,
        'start_date' => now()->subDays(30), 'end_date' => now()->subDay(),
        'next_billing_date' => now()->subDay(),
    ]);
    tenancy()->end();

    $record = seedUnmatchedC2b('reconsettle', 'RKT_RECON', 1000);

    // Admin action: attach the payment to the chosen customer.
    tenancy()->initialize($tenant);
    $payment = app(PaymentService::class)->recordC2bForCustomer($record->raw, $customer);
    $record->update(['matched' => true, 'payment_id' => $payment->id]);

    expect($payment->payment_method)->toBe('mpesa_c2b')
        ->and($payment->status)->toBe('completed')
        ->and(Subscription::find($sub->id)->status)->toBe('active');
    tenancy()->end();

    expect($record->fresh()->matched)->toBeTrue()
        ->and($record->fresh()->payment_id)->toBe($payment->id);

    Event::assertDispatched(SubscriptionActivated::class);

    $this->destroyTenant($tenant);
});

test('re-settling the same receipt does not create a duplicate payment', function () {
    ['tenant' => $tenant] = $this->createTenant('reconidem');

    tenancy()->initialize($tenant);
    $customer = Customer::create([
        'name' => 'Cust', 'email' => 'c@example.com', 'phone' => '0712000000',
        'address' => 'Addr', 'city' => 'Nairobi',
        'radius_username' => 'c.user', 'radius_password' => 'secret', 'is_active' => true,
    ]);
    Package::create(['name' => 'Pkg', 'price' => 500, 'validity_days' => 30]);
    tenancy()->end();

    $record = seedUnmatchedC2b('reconidem', 'RKT_IDEM', 500);

    tenancy()->initialize($tenant);
    $first = app(PaymentService::class)->recordC2bForCustomer($record->raw, $customer);
    $second = app(PaymentService::class)->recordC2bForCustomer($record->raw, $customer);

    expect($second->id)->toBe($first->id)
        ->and(\App\Models\Payment::where('transaction_id', 'RKT_IDEM')->count())->toBe(1);
    tenancy()->end();

    $this->destroyTenant($tenant);
});
