<?php

use App\Models\Customer;
use App\Models\Package;
use App\Models\Subscription;
use App\Services\UsageReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

function usageCustomer(): Customer
{
    return Customer::create([
        'name' => 'U', 'email' => uniqid() . '@e.com', 'phone' => '0700000000',
        'address' => 'A', 'city' => 'Nairobi', 'radius_username' => uniqid(), 'radius_password' => 'x',
    ]);
}

function usageSub(Package $package, int $mb, string $status = 'active'): Subscription
{
    return Subscription::create([
        'customer_id' => usageCustomer()->id, 'package_id' => $package->id,
        'status' => $status, 'price' => $package->price,
        'start_date' => now()->subDays(10), 'end_date' => now()->addDays(20),
        'next_billing_date' => now()->addDays(20), 'data_used_mb' => $mb,
    ]);
}

test('usage totals aggregate data across subscriptions', function () {
    ['tenant' => $tenant] = $this->createTenant('usagetotals');
    tenancy()->initialize($tenant);

    $package = Package::create(['name' => 'P', 'price' => 1000, 'download_speed' => 10, 'upload_speed' => 5, 'validity_days' => 30]);
    usageSub($package, 2000);
    usageSub($package, 6000);
    usageSub($package, 0, 'suspended'); // counts toward total (0), not active

    $totals = app(UsageReportService::class)->totals();

    expect($totals['total_mb'])->toBe(8000)
        ->and($totals['active_subscribers'])->toBe(2)
        ->and($totals['avg_mb'])->toBe(4000.0);

    $this->destroyTenant($tenant);
});

test('top consumers are ordered by data used and limited', function () {
    ['tenant' => $tenant] = $this->createTenant('usagetop');
    tenancy()->initialize($tenant);

    $package = Package::create(['name' => 'P', 'price' => 1000, 'download_speed' => 10, 'upload_speed' => 5, 'validity_days' => 30]);
    usageSub($package, 500);
    usageSub($package, 9000);
    usageSub($package, 3000);
    usageSub($package, 0); // excluded (no usage)

    $top = app(UsageReportService::class)->topConsumers(2);

    expect($top)->toHaveCount(2)
        ->and($top->first()->data_used_mb)->toBe(9000)
        ->and($top->last()->data_used_mb)->toBe(3000);

    $this->destroyTenant($tenant);
});
