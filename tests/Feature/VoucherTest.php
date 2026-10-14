<?php

use App\Models\Package;
use App\Models\Voucher;
use App\Services\VoucherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

beforeEach(function () {
    // Isolated sqlite RADIUS so we can assert redemption provisions a user.
    config()->set('database.connections.radius', [
        'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
    ]);
    DB::purge('radius');
    foreach (['radcheck', 'radreply'] as $table) {
        Schema::connection('radius')->dropIfExists($table);
        Schema::connection('radius')->create($table, function ($t) {
            $t->increments('id');
            $t->string('username');
            $t->string('attribute');
            $t->string('op', 2)->default(':=');
            $t->string('value');
        });
    }
});

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

function voucherPackage(): Package
{
    return Package::create([
        'name' => 'Hotspot 1-Day', 'price' => 50,
        'download_speed' => 5, 'upload_speed' => 2, 'validity_days' => 1,
    ]);
}

test('a batch of unused vouchers is generated with unique codes', function () {
    ['tenant' => $tenant] = $this->createTenant('vouchergen');
    tenancy()->initialize($tenant);

    $package = voucherPackage();
    $batch = app(VoucherService::class)->generateBatch($package, 20, validityDays: 1);

    expect($batch)->toHaveCount(20)
        ->and(Voucher::where('status', 'unused')->count())->toBe(20)
        ->and(Voucher::distinct('code')->count('code'))->toBe(20) // all unique
        ->and($batch->first()->batch)->toBe($batch->last()->batch);

    $this->destroyTenant($tenant);
});

test('redeeming a voucher marks it used and provisions a RADIUS user', function () {
    ['tenant' => $tenant] = $this->createTenant('voucherredeem');
    tenancy()->initialize($tenant);

    $package = voucherPackage();
    $voucher = app(VoucherService::class)->generateBatch($package, 1)->first();

    $result = app(VoucherService::class)->redeem($voucher->code, 'AA:BB:CC:DD:EE:FF');

    expect($result['success'])->toBeTrue()
        ->and($voucher->fresh()->status)->toBe('used')
        ->and($voucher->fresh()->used_by)->toBe('AA:BB:CC:DD:EE:FF');

    // RADIUS user was created for the code.
    $pw = DB::connection('radius')->table('radcheck')
        ->where('username', \App\Services\Radius\RadiusIdentity::username($voucher->code))->where('attribute', 'Cleartext-Password')->value('value');
    expect($pw)->toBe($voucher->code);
    expect(DB::connection('radius')->table('radcheck')->where('username', \App\Services\Radius\RadiusIdentity::username($voucher->code))
        ->where('attribute', 'Expiration')->value('value'))
        ->toBe((string) $voucher->fresh()->used_at->addDay()->timestamp);

    $down = DB::connection('radius')->table('radreply')
        ->where('username', \App\Services\Radius\RadiusIdentity::username($voucher->code))->where('attribute', 'WISPr-Bandwidth-Max-Down')->value('value');
    expect($down)->toBe('5000000');
    $up = DB::connection('radius')->table('radreply')
        ->where('username', \App\Services\Radius\RadiusIdentity::username($voucher->code))->where('attribute', 'WISPr-Bandwidth-Max-Up')->value('value');
    expect($up)->toBe('2000000');

    $this->destroyTenant($tenant);
});

test('a voucher cannot be redeemed twice', function () {
    ['tenant' => $tenant] = $this->createTenant('voucherdup');
    tenancy()->initialize($tenant);

    $voucher = app(VoucherService::class)->generateBatch(voucherPackage(), 1)->first();

    app(VoucherService::class)->redeem($voucher->code, 'phone-1');
    $second = app(VoucherService::class)->redeem($voucher->code, 'phone-2');

    expect($second['success'])->toBeFalse()
        ->and($second['message'])->toBe('Voucher already used');

    $this->destroyTenant($tenant);
});

test('an expired voucher is rejected', function () {
    ['tenant' => $tenant] = $this->createTenant('voucherexp');
    tenancy()->initialize($tenant);

    $package = voucherPackage();
    $voucher = Voucher::create([
        'code' => 'OLD1-OLD2', 'package_id' => $package->id, 'price' => 50,
        'validity_days' => 1, 'status' => 'unused', 'expires_at' => now()->subDay(),
    ]);

    $result = app(VoucherService::class)->redeem($voucher->code, 'phone-x');

    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toBe('Voucher expired or disabled');

    $this->destroyTenant($tenant);
});
