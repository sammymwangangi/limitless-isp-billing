<?php

use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

test('daraja credentials are encrypted at rest in the data column', function () {
    ['tenant' => $tenant] = $this->createTenant('encdaraja');

    $tenant->setDarajaCredentials([
        'consumer_key'    => 'PLAINTEXT_KEY',
        'consumer_secret' => 'PLAINTEXT_SECRET',
        'shortcode'       => '174379',
        'passkey'         => 'PLAINTEXT_PASSKEY',
    ]);

    // The raw column must contain ciphertext, never the plaintext values.
    $raw = DB::table('tenants')->where('id', 'encdaraja')->value('data');

    expect($raw)->not->toContain('PLAINTEXT_KEY')
        ->and($raw)->not->toContain('PLAINTEXT_SECRET')
        ->and($raw)->not->toContain('PLAINTEXT_PASSKEY');

    // The stored daraja value is a Laravel encrypted string. The `encrypted:array`
    // cast stores encryptString(json_encode(...)), so decrypt without unserialize
    // and JSON-decode to recover the plaintext.
    $decoded = json_decode($raw, true);
    expect($decoded['daraja'])->toBeString()
        ->and(json_decode(decrypt($decoded['daraja'], false), true))->toBe([
            'consumer_key'    => 'PLAINTEXT_KEY',
            'consumer_secret' => 'PLAINTEXT_SECRET',
            'shortcode'       => '174379',
            'passkey'         => 'PLAINTEXT_PASSKEY',
        ]);

    $this->destroyTenant($tenant);
});

test('the getter transparently decrypts credentials on a fresh read', function () {
    ['tenant' => $tenant] = $this->createTenant('encreadback');

    $tenant->setDarajaCredentials([
        'consumer_key'    => 'CK',
        'consumer_secret' => 'CS',
        'shortcode'       => '600100',
        'passkey'         => 'PK',
    ]);

    // Re-fetch from the database (no in-memory caching) and read back.
    $fresh = Tenant::find('encreadback');

    expect($fresh->getDarajaCredentials())->toBe([
        'consumer_key'    => 'CK',
        'consumer_secret' => 'CS',
        'shortcode'       => '600100',
        'passkey'         => 'PK',
    ]);

    $this->destroyTenant($tenant);
});

test('mobilesync and mikrotik credentials are also encrypted and round-trip', function () {
    ['tenant' => $tenant] = $this->createTenant('encothers');

    $tenant->setMobilesyncCredentials(['api_key' => 'MS_SECRET', 'sender_id' => 'ACME']);
    $tenant->setMikrotikCredentials(['host' => '10.0.0.1', 'password' => 'MT_SECRET']);

    $raw = DB::table('tenants')->where('id', 'encothers')->value('data');
    expect($raw)->not->toContain('MS_SECRET')
        ->and($raw)->not->toContain('MT_SECRET');

    $fresh = Tenant::find('encothers');
    expect($fresh->getMobilesyncCredentials())->toBe(['api_key' => 'MS_SECRET', 'sender_id' => 'ACME'])
        ->and($fresh->getMikrotikCredentials())->toBe(['host' => '10.0.0.1', 'password' => 'MT_SECRET']);

    $this->destroyTenant($tenant);
});

test('an unconfigured credential returns an empty array', function () {
    ['tenant' => $tenant] = $this->createTenant('encempty');

    $fresh = Tenant::find('encempty');

    expect($fresh->getDarajaCredentials())->toBe([])
        ->and($fresh->getMobilesyncCredentials())->toBe([])
        ->and($fresh->getMikrotikCredentials())->toBe([]);

    $this->destroyTenant($tenant);
});

test('updating credentials re-encrypts and does not leak the previous value', function () {
    ['tenant' => $tenant] = $this->createTenant('encupdate');

    $tenant->setDarajaCredentials(['consumer_key' => 'OLD_KEY', 'consumer_secret' => 'S', 'shortcode' => '1', 'passkey' => 'P']);
    $tenant->setDarajaCredentials(['consumer_key' => 'NEW_KEY', 'consumer_secret' => 'S', 'shortcode' => '1', 'passkey' => 'P']);

    $raw = DB::table('tenants')->where('id', 'encupdate')->value('data');
    expect($raw)->not->toContain('OLD_KEY')
        ->and($raw)->not->toContain('NEW_KEY');

    expect(Tenant::find('encupdate')->getDarajaCredentials()['consumer_key'])->toBe('NEW_KEY');

    $this->destroyTenant($tenant);
});
