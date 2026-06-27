<?php

use App\Models\Customer;
use App\Models\Device;
use App\Models\Invoice;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Router;
use App\Models\Subscription;
use App\Services\Dashboard\DashboardMetrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesTenant;

/** Backdate a model's updated_at directly (mass-assignment guards updated_at). */
function backdate(string $table, int $id, \Illuminate\Support\Carbon $when): void
{
    DB::table($table)->where('id', $id)->update(['updated_at' => $when]);
}

uses(RefreshDatabase::class, CreatesTenant::class);

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

function customer(string $email): Customer
{
    return Customer::create([
        'name' => 'C', 'email' => $email, 'address' => 'A', 'city' => 'N',
        'radius_username' => 'ru' . uniqid(), 'radius_password' => 'p',
    ]);
}

function subscription(Customer $c, Package $p, array $overrides = []): Subscription
{
    return Subscription::create(array_merge([
        'customer_id' => $c->id, 'package_id' => $p->id, 'status' => 'active',
        'price' => 100, 'start_date' => now()->subDays(10), 'end_date' => now()->addDays(20),
        'next_billing_date' => now()->addDays(20),
    ], $overrides));
}

test('revenue today sums only completed payments updated today', function () {
    ['tenant' => $tenant] = $this->createTenant('dmrev');
    tenancy()->initialize($tenant);

    $c = customer('rev@d.com');

    Payment::create(['customer_id' => $c->id, 'amount' => 500, 'payment_method' => 'mpesa', 'transaction_id' => 't1', 'status' => 'completed']);
    Payment::create(['customer_id' => $c->id, 'amount' => 300, 'payment_method' => 'mpesa', 'transaction_id' => 't2', 'status' => 'completed']);
    Payment::create(['customer_id' => $c->id, 'amount' => 999, 'payment_method' => 'mpesa', 'transaction_id' => 't3', 'status' => 'pending']);

    // A completed payment from a previous day must not count.
    $old = Payment::create(['customer_id' => $c->id, 'amount' => 700, 'payment_method' => 'mpesa', 'transaction_id' => 't4', 'status' => 'completed']);
    backdate('payments', $old->id, now()->subDays(2));

    expect((new DashboardMetrics())->revenueToday())->toBe(800.0);

    $this->destroyTenant($tenant);
});

test('active subscriptions and online devices are counted', function () {
    ['tenant' => $tenant] = $this->createTenant('dmcounts');
    tenancy()->initialize($tenant);

    $p = Package::create(['name' => 'P', 'price' => 100, 'validity_days' => 30]);
    $c = customer('cnt@d.com');

    subscription($c, $p, ['status' => 'active']);
    subscription($c, $p, ['status' => 'active']);
    subscription($c, $p, ['status' => 'suspended']);

    $router = Router::create([
        'name' => 'R1', 'ip_address' => '10.0.0.1', 'nas_identifier' => 'nas1',
        'api_username' => 'admin', 'api_password' => 'pw',
    ]);

    Device::create(['customer_id' => $c->id, 'router_id' => $router->id, 'mac_address' => 'AA:1', 'type' => 'cpe', 'username' => 'd1', 'password' => 'p', 'status' => 'active', 'last_seen' => now()->subMinute()]);
    Device::create(['customer_id' => $c->id, 'router_id' => $router->id, 'mac_address' => 'AA:2', 'type' => 'cpe', 'username' => 'd2', 'password' => 'p', 'status' => 'active', 'last_seen' => now()->subMinutes(30)]);

    $metrics = new DashboardMetrics();
    expect($metrics->activeSubscriptions())->toBe(2)
        ->and($metrics->onlineNow())->toBe(1);

    $this->destroyTenant($tenant);
});

test('action queues bucket subscriptions and invoices correctly', function () {
    ['tenant' => $tenant] = $this->createTenant('dmqueues');
    tenancy()->initialize($tenant);

    $p = Package::create(['name' => 'P', 'price' => 100, 'validity_days' => 30]);
    $c = customer('q@d.com');

    // Renewal due within 48h (also within 7 days)
    subscription($c, $p, ['status' => 'active', 'end_date' => now()->addDay()]);
    // Expiring within 7 days but not 48h
    subscription($c, $p, ['status' => 'active', 'end_date' => now()->addDays(5)]);
    // Healthy, far future
    subscription($c, $p, ['status' => 'active', 'end_date' => now()->addDays(60)]);
    // Churned
    subscription($c, $p, ['status' => 'cancelled', 'end_date' => now()->subDays(5)]);

    // Overdue invoice + a paid one
    Invoice::create(['customer_id' => $c->id, 'invoice_number' => 'INV1', 'amount' => 100, 'total_amount' => 116, 'status' => 'pending', 'due_date' => now()->subDay()]);
    Invoice::create(['customer_id' => $c->id, 'invoice_number' => 'INV2', 'amount' => 100, 'total_amount' => 116, 'status' => 'paid', 'due_date' => now()->subDay()]);

    $m = new DashboardMetrics();
    expect($m->renewalsDue(48)->count())->toBe(1)
        ->and($m->expiringSoon(7)->count())->toBe(2)
        ->and($m->churnedSubscriptions()->count())->toBe(1)
        ->and($m->overdueInvoices()->count())->toBe(1);

    $this->destroyTenant($tenant);
});

test('at-risk subscribers are active subscriptions with no recent completed payment', function () {
    ['tenant' => $tenant] = $this->createTenant('dmrisk');
    tenancy()->initialize($tenant);

    $p = Package::create(['name' => 'P', 'price' => 100, 'validity_days' => 30]);

    // Healthy: active sub with a recent completed payment
    $c1 = customer('healthy@d.com');
    $s1 = subscription($c1, $p);
    Payment::create(['customer_id' => $c1->id, 'subscription_id' => $s1->id, 'amount' => 100, 'payment_method' => 'mpesa', 'transaction_id' => 'r1', 'status' => 'completed']);

    // At-risk: active sub whose only completed payment is 40 days old
    $c2 = customer('stale@d.com');
    $s2 = subscription($c2, $p);
    $old = Payment::create(['customer_id' => $c2->id, 'subscription_id' => $s2->id, 'amount' => 100, 'payment_method' => 'mpesa', 'transaction_id' => 'r2', 'status' => 'completed']);
    backdate('payments', $old->id, now()->subDays(40));

    // At-risk: active sub with no payments at all
    $c3 = customer('never@d.com');
    subscription($c3, $p);

    expect((new DashboardMetrics())->atRiskSubscribers(30)->count())->toBe(2);

    $this->destroyTenant($tenant);
});
