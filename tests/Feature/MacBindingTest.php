<?php

use App\Models\MacBinding;
use App\Models\Package;
use App\Services\MacBindingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

beforeEach(function () {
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

test('MAC normalisation produces upper-case colon form', function () {
    expect(MacBinding::normalizeMac('aa-bb-cc-dd-ee-ff'))->toBe('AA:BB:CC:DD:EE:FF')
        ->and(MacBinding::normalizeMac('aabbccddeeff'))->toBe('AA:BB:CC:DD:EE:FF');
});

test('binding a MAC creates the record and a RADIUS user with bandwidth', function () {
    ['tenant' => $tenant] = $this->createTenant('macbind');
    tenancy()->initialize($tenant);

    $package = Package::create([
        'name' => 'Hotspot', 'price' => 100, 'download_speed' => 8, 'upload_speed' => 4, 'validity_days' => 30,
    ]);

    $binding = app(MacBindingService::class)->bind('aa:bb:cc:11:22:33', null, $package, 'Front desk AP');

    expect($binding->mac_address)->toBe('AA:BB:CC:11:22:33')
        ->and($binding->status)->toBe('active');

    $pw = DB::connection('radius')->table('radcheck')
        ->where('username', \App\Services\Radius\RadiusIdentity::username('AA:BB:CC:11:22:33'))->where('attribute', 'Cleartext-Password')->value('value');
    expect($pw)->toBe('AA:BB:CC:11:22:33');

    $down = DB::connection('radius')->table('radreply')
        ->where('username', \App\Services\Radius\RadiusIdentity::username('AA:BB:CC:11:22:33'))->where('attribute', 'WISPr-Bandwidth-Max-Down')->value('value');
    expect($down)->toBe('8000000');

    $this->destroyTenant($tenant);
});

test('unbinding removes the RADIUS user and the record', function () {
    ['tenant' => $tenant] = $this->createTenant('macunbind');
    tenancy()->initialize($tenant);

    $binding = app(MacBindingService::class)->bind('aabbccddeeff');
    app(MacBindingService::class)->unbind($binding);

    expect(MacBinding::where('mac_address', 'AA:BB:CC:DD:EE:FF')->exists())->toBeFalse()
        ->and(DB::connection('radius')->table('radcheck')->where('username', \App\Services\Radius\RadiusIdentity::username('AA:BB:CC:DD:EE:FF'))->exists())->toBeFalse();

    $this->destroyTenant($tenant);
});

test('blocking a MAC revokes RADIUS access but keeps the record', function () {
    ['tenant' => $tenant] = $this->createTenant('macblock');
    tenancy()->initialize($tenant);

    $binding = app(MacBindingService::class)->bind('aabbccddeeff');
    app(MacBindingService::class)->block($binding);

    expect($binding->fresh()->status)->toBe('blocked')
        ->and(DB::connection('radius')->table('radcheck')->where('username', \App\Services\Radius\RadiusIdentity::username('AA:BB:CC:DD:EE:FF'))->exists())->toBeFalse();

    $this->destroyTenant($tenant);
});
