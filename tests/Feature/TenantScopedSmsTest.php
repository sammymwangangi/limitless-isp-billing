<?php

use App\Exceptions\SmsNotConfiguredException;
use App\Models\SMS;
use App\Services\Sms\SmsProviderFactory;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

// ---------------------------------------------------------------------------
// Fail-loud behaviour
// ---------------------------------------------------------------------------

test('sending fails loudly when no provider is configured', function () {
    ['tenant' => $tenant] = $this->createTenant('smsnoprov');
    tenancy()->initialize($tenant);

    expect(fn () => (new SmsService())->send('254700111222', 'hi'))
        ->toThrow(SmsNotConfiguredException::class);

    $this->destroyTenant($tenant);
});

test('sending fails loudly when provider is set but credentials are incomplete', function () {
    ['tenant' => $tenant] = $this->createTenant('smspartial');
    $tenant->setSmsProvider(SmsProviderFactory::AFRICAS_TALKING);
    $tenant->setAfricasTalkingCredentials(['username' => 'acme']); // missing api_key, sender_id

    tenancy()->initialize($tenant);

    expect(fn () => (new SmsService())->send('254700111222', 'hi'))
        ->toThrow(SmsNotConfiguredException::class);

    $this->destroyTenant($tenant);
});

test('the factory throws when there is no active tenant', function () {
    expect(fn () => app(SmsProviderFactory::class)->forCurrentTenant())
        ->toThrow(SmsNotConfiguredException::class);
});

// ---------------------------------------------------------------------------
// MobileSync provider uses the tenant's own credentials + Sender ID
// ---------------------------------------------------------------------------

test('a MobileSync tenant sends via MobileSync with its own Sender ID', function () {
    Http::fake(['*mobilesync*' => Http::response(['success' => true], 200)]);

    ['tenant' => $tenant] = $this->createTenant('smsmobi');
    $tenant->setSmsProvider(SmsProviderFactory::MOBILESYNC);
    $tenant->setMobilesyncCredentials([
        'api_key'   => 'MOBI_KEY',
        'sender_id' => 'ACMEISP',
        'client_id' => 'CID-1',
    ]);

    tenancy()->initialize($tenant);

    expect((new SmsService())->send('254700111222', 'Hello'))->toBeTrue();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'mobilesync')
        && data_get($request->data(), 'SenderId') === 'ACMEISP'
        && data_get($request->data(), 'ApiKey') === 'MOBI_KEY'
        && data_get($request->data(), 'ClientId') === 'CID-1');

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Africa's Talking provider uses the tenant's own credentials + Sender ID
// ---------------------------------------------------------------------------

test('an Africa\'s Talking tenant sends via AT with its own Sender ID and api key', function () {
    Http::fake(['*africastalking*' => Http::response([
        'SMSMessageData' => [
            'Message'    => 'Sent to 1/1',
            'Recipients' => [['number' => '+254700111222', 'status' => 'Success', 'statusCode' => 101]],
        ],
    ], 201)]);

    ['tenant' => $tenant] = $this->createTenant('smsat');
    $tenant->setSmsProvider(SmsProviderFactory::AFRICAS_TALKING);
    $tenant->setAfricasTalkingCredentials([
        'username'  => 'acmeisp',
        'api_key'   => 'AT_KEY',
        'sender_id' => 'ACME-AT',
    ]);

    tenancy()->initialize($tenant);

    expect((new SmsService())->send('254700111222', 'Hello'))->toBeTrue();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'africastalking')
        && $request->hasHeader('apiKey', 'AT_KEY')
        && data_get($request->data(), 'username') === 'acmeisp'
        && data_get($request->data(), 'from') === 'ACME-AT');

    $this->destroyTenant($tenant);
});

test('Africa\'s Talking reports failure when no recipient is accepted', function () {
    Http::fake(['*africastalking*' => Http::response([
        'SMSMessageData' => [
            'Message'    => 'InsufficientBalance',
            'Recipients' => [],
        ],
    ], 201)]);

    ['tenant' => $tenant] = $this->createTenant('smsatfail');
    $tenant->setSmsProvider(SmsProviderFactory::AFRICAS_TALKING);
    $tenant->setAfricasTalkingCredentials([
        'username'  => 'acmeisp',
        'api_key'   => 'AT_KEY',
        'sender_id' => 'ACME-AT',
    ]);

    tenancy()->initialize($tenant);

    expect((new SmsService())->send('254700111222', 'Hello'))->toBeFalse();

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Per-tenant isolation: different providers and Sender IDs side by side
// ---------------------------------------------------------------------------

test('two tenants send through their own distinct providers and Sender IDs', function () {
    Http::fake([
        '*mobilesync*'    => Http::response(['success' => true], 200),
        '*africastalking*' => Http::response([
            'SMSMessageData' => ['Recipients' => [['status' => 'Success']]],
        ], 201),
    ]);

    ['tenant' => $tenantA] = $this->createTenant('smsisoa');
    $tenantA->setSmsProvider(SmsProviderFactory::MOBILESYNC);
    $tenantA->setMobilesyncCredentials(['api_key' => 'A_KEY', 'sender_id' => 'TENANT-A', 'client_id' => 'CA']);

    ['tenant' => $tenantB] = $this->createTenant('smsisob');
    $tenantB->setSmsProvider(SmsProviderFactory::AFRICAS_TALKING);
    $tenantB->setAfricasTalkingCredentials(['username' => 'tenantb', 'api_key' => 'B_KEY', 'sender_id' => 'TENANT-B']);

    tenancy()->initialize($tenantA);
    (new SmsService())->send('254700000001', 'A');
    tenancy()->end();

    tenancy()->initialize($tenantB);
    (new SmsService())->send('254700000002', 'B');
    tenancy()->end();

    // Tenant A's message went out over MobileSync with Sender ID TENANT-A.
    Http::assertSent(fn ($request) => str_contains($request->url(), 'mobilesync')
        && data_get($request->data(), 'SenderId') === 'TENANT-A');

    // Tenant B's message went out over Africa's Talking with Sender ID TENANT-B.
    Http::assertSent(fn ($request) => str_contains($request->url(), 'africastalking')
        && data_get($request->data(), 'from') === 'TENANT-B');

    $this->destroyTenant($tenantA);
    $this->destroyTenant($tenantB);
});

// ---------------------------------------------------------------------------
// AT credentials are encrypted at rest
// ---------------------------------------------------------------------------

// ---------------------------------------------------------------------------
// sendSMS updates the SMS record status (tenant-scoped)
// ---------------------------------------------------------------------------

test('sendSMS marks the record sent on success', function () {
    Http::fake(['*mobilesync*' => Http::response(['status' => 'success'], 200)]);

    ['tenant' => $tenant] = $this->createTenant('smsmodelok');
    $tenant->setSmsProvider(SmsProviderFactory::MOBILESYNC);
    $tenant->setMobilesyncCredentials(['api_key' => 'MOBI_KEY', 'sender_id' => 'ACMEISP', 'client_id' => 'CID-1']);
    tenancy()->initialize($tenant);

    $sms = SMS::create([
        'recipient' => '254724336814',
        'message'   => 'Payment received',
        'status'    => 'pending',
        'type'      => 'custom',
    ]);

    expect((new SmsService())->sendSMS($sms))->toBeTrue()
        ->and($sms->fresh()->status)->toBe('sent')
        ->and($sms->fresh()->delivery_status)->toBe('delivered')
        ->and($sms->fresh()->sent_at)->not->toBeNull()
        ->and($sms->fresh()->error_message)->toBeNull();

    $this->destroyTenant($tenant);
});

test('sendSMS marks the record failed on gateway error', function () {
    Http::fake(['*mobilesync*' => Http::response([], 500)]);

    ['tenant' => $tenant] = $this->createTenant('smsmodelfail');
    $tenant->setSmsProvider(SmsProviderFactory::MOBILESYNC);
    $tenant->setMobilesyncCredentials(['api_key' => 'MOBI_KEY', 'sender_id' => 'ACMEISP', 'client_id' => 'CID-1']);
    tenancy()->initialize($tenant);

    $sms = SMS::create([
        'recipient' => '254724336814',
        'message'   => 'Payment received',
        'status'    => 'pending',
        'type'      => 'custom',
    ]);

    expect((new SmsService())->sendSMS($sms))->toBeFalse()
        ->and($sms->fresh()->status)->toBe('failed')
        ->and($sms->fresh()->delivery_status)->toBe('failed')
        ->and($sms->fresh()->sent_at)->toBeNull()
        ->and($sms->fresh()->error_message)->not->toBeNull();

    $this->destroyTenant($tenant);
});

test('Africa\'s Talking credentials are encrypted at rest', function () {
    ['tenant' => $tenant] = $this->createTenant('smsatenc');
    $tenant->setAfricasTalkingCredentials([
        'username'  => 'acmeisp',
        'api_key'   => 'AT_SECRET_KEY',
        'sender_id' => 'ACME-AT',
    ]);

    $raw = DB::table('tenants')->where('id', 'smsatenc')->value('data');
    expect($raw)->not->toContain('AT_SECRET_KEY');

    $fresh = App\Models\Tenant::find('smsatenc');
    expect($fresh->getAfricasTalkingCredentials()['api_key'])->toBe('AT_SECRET_KEY');

    $this->destroyTenant($tenant);
});
