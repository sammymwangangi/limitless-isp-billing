<?php

use App\Services\Sms\AfricasTalkingProvider;
use App\Services\Sms\MobileSyncProvider;
use Illuminate\Support\Facades\Http;

// Providers are standalone and tenant-agnostic once constructed — no DB needed.

// ---------------------------------------------------------------------------
// MobileSync
// ---------------------------------------------------------------------------

function mobileSync(): MobileSyncProvider
{
    return new MobileSyncProvider('test-api-key', 'TestSender', 'testclient');
}

test('mobilesync send posts the correct payload and returns true on success', function () {
    Http::fake(['sms.mobilesync.co.ke/*' => Http::response(['status' => 'success'], 200)]);

    expect(mobileSync()->send('254724336814', 'Hello from tests'))->toBeTrue();

    Http::assertSent(function ($request) {
        $body = $request->data();

        return $request->url() === 'https://sms.mobilesync.co.ke/v1/sms/SendBulkSMS'
            && $body['ApiKey'] === 'test-api-key'
            && $body['SenderId'] === 'TestSender'
            && $body['ClientId'] === 'testclient'
            && count($body['MessageParameters']) === 1
            && $body['MessageParameters'][0]['Number'] === '254724336814'
            && $body['MessageParameters'][0]['Text'] === 'Hello from tests';
    });
});

test('mobilesync send returns false on API and server errors', function () {
    Http::fake(['sms.mobilesync.co.ke/*' => Http::response(['error' => 'Unauthorized'], 401)]);
    expect(mobileSync()->send('254724336814', 'Hello'))->toBeFalse();

    Http::fake(['sms.mobilesync.co.ke/*' => Http::response([], 500)]);
    expect(mobileSync()->send('254724336814', 'Hello'))->toBeFalse();
});

test('mobilesync send returns false on a network exception', function () {
    Http::fake(['sms.mobilesync.co.ke/*' => fn () => throw new \Exception('Connection refused')]);

    expect(mobileSync()->send('254724336814', 'Hello'))->toBeFalse();
});

test('mobilesync sendBulk posts all recipients in one request and counts them', function () {
    Http::fake(['sms.mobilesync.co.ke/*' => Http::response(['status' => 'success'], 200)]);

    $recipients = ['254724336814', '254711223344', '254799887766'];
    $result = mobileSync()->sendBulk($recipients, 'Bulk message');

    expect($result)->toBe(['success' => 3, 'failed' => 0]);

    Http::assertSentCount(1);
    Http::assertSent(function ($request) use ($recipients) {
        $body = $request->data();

        return count($body['MessageParameters']) === 3
            && array_column($body['MessageParameters'], 'Number') === $recipients
            && array_unique(array_column($body['MessageParameters'], 'Text')) === ['Bulk message'];
    });
});

test('mobilesync sendBulk reports all failed on error and exception', function () {
    Http::fake(['sms.mobilesync.co.ke/*' => Http::response([], 500)]);
    expect(mobileSync()->sendBulk(['254724336814', '254711223344'], 'Hi'))
        ->toBe(['success' => 0, 'failed' => 2]);

    Http::fake(['sms.mobilesync.co.ke/*' => fn () => throw new \Exception('Timeout')]);
    expect(mobileSync()->sendBulk(['254724336814', '254711223344', '254733445566'], 'Hi'))
        ->toBe(['success' => 0, 'failed' => 3]);
});

// ---------------------------------------------------------------------------
// Africa's Talking
// ---------------------------------------------------------------------------

test('africas talking send posts username/from/apiKey and returns true on Success', function () {
    Http::fake(['*africastalking*' => Http::response([
        'SMSMessageData' => ['Recipients' => [['status' => 'Success']]],
    ], 201)]);

    $provider = new AfricasTalkingProvider('acmeisp', 'AT_KEY', 'ACME-AT');

    expect($provider->send('254724336814', 'Hello'))->toBeTrue();

    Http::assertSent(fn ($request) => str_contains($request->url(), 'api.africastalking.com')
        && $request->hasHeader('apiKey', 'AT_KEY')
        && $request->data()['username'] === 'acmeisp'
        && $request->data()['from'] === 'ACME-AT'
        && $request->data()['to'] === '254724336814');
});

test('africas talking uses the sandbox endpoint when username is sandbox', function () {
    Http::fake(['*africastalking*' => Http::response([
        'SMSMessageData' => ['Recipients' => [['status' => 'Success']]],
    ], 201)]);

    (new AfricasTalkingProvider('sandbox', 'AT_KEY', 'SBX'))->send('254724336814', 'Hi');

    Http::assertSent(fn ($request) => str_contains($request->url(), 'api.sandbox.africastalking.com'));
});

test('africas talking sendBulk counts only Success recipients', function () {
    Http::fake(['*africastalking*' => Http::response([
        'SMSMessageData' => ['Recipients' => [
            ['status' => 'Success'],
            ['status' => 'UserInBlacklist'],
            ['status' => 'Success'],
        ]],
    ], 201)]);

    $result = (new AfricasTalkingProvider('acmeisp', 'AT_KEY', 'ACME-AT'))
        ->sendBulk(['254700000001', '254700000002', '254700000003'], 'Hi');

    expect($result)->toBe(['success' => 2, 'failed' => 1]);
});
