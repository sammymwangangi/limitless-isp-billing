<?php

use App\Models\Customer;
use App\Models\Device;
use App\Models\Invoice;
use App\Models\MpesaC2bTransaction;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Router;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantInvoice;
use App\Models\User;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
    $prefix = config('tenancy.database.prefix', 'isp_');
    DB::statement("DROP DATABASE IF EXISTS `{$prefix}demo`");
});

test('the demo seeder provisions a complete, realistic tenant', function () {
    $this->seed(DemoDataSeeder::class);

    // Central: tenant, domain, platform admin, platform billing, orphan payment.
    $tenant = Tenant::find('demo');
    expect($tenant)->not->toBeNull()
        ->and($tenant->plan)->toBe('growth')
        ->and(DB::table('domains')->where('tenant_id', 'demo')->exists())->toBeTrue()
        ->and(User::where('email', 'admin@example.com')->where('type', 'admin')->exists())->toBeTrue()
        ->and(TenantInvoice::where('tenant_id', 'demo')->count())->toBe(3)
        ->and(TenantInvoice::where('tenant_id', 'demo')->where('status', 'pending')->count())->toBe(1)
        ->and(MpesaC2bTransaction::where('tenant_id', 'demo')->where('matched', false)->count())->toBe(1);

    // Tenant DB: the full customer/billing/network picture.
    tenancy()->initialize($tenant);

    expect(Customer::count())->toBe(10)
        ->and(Package::count())->toBe(4)
        ->and(User::where('email', 'admin@demo.test')->where('type', 'admin')->exists())->toBeTrue()
        ->and(Subscription::where('status', 'active')->count())->toBe(5)
        ->and(Subscription::where('status', 'pending_payment')->count())->toBe(2)
        ->and(Subscription::where('status', 'suspended')->count())->toBe(2)
        ->and(Subscription::where('status', 'expired')->count())->toBe(1)
        ->and(Invoice::count())->toBe(10)
        ->and(Payment::where('status', 'completed')->count())->toBe(6)
        ->and(Payment::where('status', 'pending')->count())->toBe(2)
        ->and(Router::count())->toBe(2)
        ->and(Device::count())->toBe(10)
        ->and(\App\Models\Voucher::count())->toBe(30)
        ->and(\App\Models\Voucher::where('status', 'used')->count())->toBe(8)
        ->and(\App\Models\MacBinding::count())->toBe(3);

    tenancy()->end();
});

test('the demo seeder is re-runnable (clean slate each time)', function () {
    $this->seed(DemoDataSeeder::class);
    $this->seed(DemoDataSeeder::class);

    // No duplication despite two runs.
    expect(Tenant::where('id', 'demo')->count())->toBe(1)
        ->and(TenantInvoice::where('tenant_id', 'demo')->count())->toBe(3);

    tenancy()->initialize(Tenant::find('demo'));
    expect(Customer::count())->toBe(10);
    tenancy()->end();
});
