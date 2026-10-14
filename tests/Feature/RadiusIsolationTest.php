<?php

use App\Services\Radius\RadiusIdentity;
use App\Services\Radius\RadiusProvisioner;
use App\Services\Radius\RadiusExpiry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

beforeEach(function () {
    config(['database.connections.radius' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
    DB::purge('radius');
    foreach (['radcheck', 'radreply'] as $table) {
        Schema::connection('radius')->create($table, function ($t) {
            $t->increments('id');
            $t->string('username');
            $t->string('attribute');
            $t->string('op');
            $t->string('value');
            $t->unique(['username', 'attribute']);
        });
    }
});

test('the same login and MAC remain independent across ISP switches and renewals', function () {
    ['tenant' => $a] = $this->createTenant('isolationa');
    ['tenant' => $b] = $this->createTenant('isolationb');
    $writer = app(RadiusProvisioner::class); // Reused service must not cache a tenant.
    try {
        tenancy()->initialize($a);
        $writer->setUser('customer', 'password-a', ['Mikrotik-Rate-Limit' => '2M/5M']);
        $writer->setUser('AA:BB:CC:DD:EE:FF', 'mac-a');
        app(RadiusExpiry::class)->set('customer', now()->addDay());
        $keyA = RadiusIdentity::username('customer');

        tenancy()->initialize($b);
        $writer->setUser('customer', 'password-b', ['Mikrotik-Rate-Limit' => '10M/20M']);
        $writer->setUser('AA:BB:CC:DD:EE:FF', 'mac-b');
        app(RadiusExpiry::class)->set('customer', now()->addMinutes(5));
        $keyB = RadiusIdentity::username('customer');
        expect($keyA)->not->toBe($keyB);
        expect(DB::connection('radius')->table('radcheck')->where('username', $keyA)->where('attribute', 'Cleartext-Password')->value('value'))->toBe('password-a');
        $writer->removeUser('customer');
        $writer->removeUser('AA:BB:CC:DD:EE:FF');
        expect(DB::connection('radius')->table('radcheck')->where('username', $keyB)->exists())->toBeFalse();
        tenancy()->initialize($a);
        expect(DB::connection('radius')->table('radreply')->where('username', $keyA)->value('value'))->toBe('2M/5M');
        expect(DB::connection('radius')->table('radcheck')->where('username', RadiusIdentity::username('AA:BB:CC:DD:EE:FF'))->value('value'))->toBe('mac-a');
        // A supplied namespace cannot escape the active ISP.
        expect(RadiusIdentity::username($keyB))->toStartWith(RadiusIdentity::prefix());
    } finally {
        $this->destroyTenant($a);
        $this->destroyTenant($b);
    }
});

test('central requests cannot write or delete subscriber credentials', function () {
    tenancy()->end();
    $writer = app(RadiusProvisioner::class);
    expect(fn () => $writer->setUser('customer', 'password'))->toThrow(LogicException::class);
    expect(fn () => $writer->removeUser('customer'))->toThrow(LogicException::class);
    expect(fn () => app(RadiusExpiry::class)->set('customer', now()))->toThrow(LogicException::class);
    expect(DB::connection('radius')->table('radcheck')->count())->toBe(0);
});
