<?php

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantInvoice;
use App\Services\Billing\TenantBillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/** Insert a tenant row directly — billing only reads central columns, so we skip
 *  the (slow) per-tenant database provisioning. */
function billingTenant(string $id, string $plan, bool $active = true, array $extra = []): void
{
    DB::table('tenants')->insert(array_merge([
        'id'         => $id,
        'name'       => ucfirst($id),
        'slug'       => $id,
        'plan'       => $plan,
        'is_active'  => $active,
        'created_at' => now(),
        'updated_at' => now(),
    ], $extra));
}

function growthPlan(float $monthly = 5000, float $setup = 2000): Plan
{
    // The plans migration seeds defaults, so upsert rather than insert.
    return Plan::updateOrCreate(
        ['slug' => 'growth'],
        [
            'name' => 'Growth',
            'price_monthly' => $monthly, 'setup_fee' => $setup,
            'price_unit' => 'flat', 'trial_days' => 14, 'is_active' => true,
        ],
    );
}

test('billing raises a setup fee and monthly subscription for a paid tenant, but not for a trial tenant', function () {
    growthPlan();
    billingTenant('paidco', 'growth');
    billingTenant('trialco', 'trial', true, ['trial_ends_at' => now()->addDays(10)]);

    app(TenantBillingService::class)->runBilling();

    expect(TenantInvoice::where('tenant_id', 'paidco')->where('type', 'setup')->count())->toBe(1)
        ->and(TenantInvoice::where('tenant_id', 'paidco')->where('type', 'subscription')->count())->toBe(1)
        ->and(TenantInvoice::where('tenant_id', 'trialco')->count())->toBe(0);
});

test('a second billing run in the same month does not duplicate invoices', function () {
    growthPlan();
    billingTenant('paidco', 'growth');

    $svc = app(TenantBillingService::class);
    $svc->runBilling();
    $svc->runBilling();

    // Exactly one setup + one subscription for the month.
    expect(TenantInvoice::where('tenant_id', 'paidco')->count())->toBe(2);
});

test('a free/unpriced plan is not billed', function () {
    Plan::updateOrCreate(
        ['slug' => 'free'],
        ['name' => 'Free', 'price_monthly' => 0, 'setup_fee' => 0,
         'price_unit' => 'flat', 'trial_days' => 0, 'is_active' => true],
    );
    billingTenant('freeco', 'free');

    app(TenantBillingService::class)->runBilling();

    expect(TenantInvoice::where('tenant_id', 'freeco')->count())->toBe(0);
});

test('a tenant with an invoice overdue past the grace period is suspended', function () {
    config()->set('platform_billing.grace_days', 7);
    growthPlan();
    billingTenant('lateco', 'growth', true);

    TenantInvoice::create([
        'tenant_id' => 'lateco', 'type' => 'subscription', 'amount' => 5000,
        'period_start' => today()->subDays(40)->startOfMonth(),
        'due_date' => today()->subDays(20), 'status' => 'overdue',
    ]);

    $suspended = app(TenantBillingService::class)->suspendOverdueTenants();

    expect($suspended)->toBe(1)
        ->and((bool) Tenant::find('lateco')->is_active)->toBeFalse();
});

test('paying the outstanding invoice reactivates a suspended tenant', function () {
    growthPlan();
    billingTenant('backco', 'growth', false); // already suspended

    $invoice = TenantInvoice::create([
        'tenant_id' => 'backco', 'type' => 'subscription', 'amount' => 5000,
        'period_start' => today()->startOfMonth(),
        'due_date' => today()->subDays(20), 'status' => 'overdue',
    ]);

    app(TenantBillingService::class)->markInvoicePaid($invoice, 'manual', 'MPESA-REF-1');

    expect($invoice->fresh()->status)->toBe('paid')
        ->and($invoice->fresh()->payment_reference)->toBe('MPESA-REF-1')
        ->and((bool) Tenant::find('backco')->is_active)->toBeTrue();
});

test('paying one of several outstanding invoices does not reactivate the tenant', function () {
    growthPlan();
    billingTenant('stillowe', 'growth', false);

    $a = TenantInvoice::create([
        'tenant_id' => 'stillowe', 'type' => 'setup', 'amount' => 2000,
        'due_date' => today()->subDays(20), 'status' => 'overdue',
    ]);
    TenantInvoice::create([
        'tenant_id' => 'stillowe', 'type' => 'subscription', 'amount' => 5000,
        'period_start' => today()->startOfMonth(),
        'due_date' => today()->subDays(20), 'status' => 'overdue',
    ]);

    app(TenantBillingService::class)->markInvoicePaid($a);

    // One invoice still outstanding — tenant stays suspended.
    expect((bool) Tenant::find('stillowe')->is_active)->toBeFalse();
});
