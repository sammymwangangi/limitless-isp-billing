<?php

namespace Tests\Feature;

use App\Models\SMS;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsServiceTest extends TestCase
{
    use RefreshDatabase;

    private SmsService $service;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.mobilesync.api_key'   => 'test-api-key',
            'services.mobilesync.sender_id' => 'TestSender',
            'services.mobilesync.client_id' => 'testclient',
        ]);

        $this->service = new SmsService();
    }

    // -------------------------------------------------------------------------
    // Single SMS
    // -------------------------------------------------------------------------

    public function test_send_single_sms_returns_true_on_success(): void
    {
        Http::fake([
            'sms.mobilesync.co.ke/*' => Http::response(['status' => 'success'], 200),
        ]);

        $result = $this->service->send('254724336814', 'Hello from tests');

        $this->assertTrue($result);
    }

    public function test_send_single_sms_posts_correct_payload(): void
    {
        Http::fake([
            'sms.mobilesync.co.ke/*' => Http::response(['status' => 'success'], 200),
        ]);

        $this->service->send('254724336814', 'Hello from tests');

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
    }

    public function test_send_single_sms_returns_false_on_api_error(): void
    {
        Http::fake([
            'sms.mobilesync.co.ke/*' => Http::response(['error' => 'Unauthorized'], 401),
        ]);

        $result = $this->service->send('254724336814', 'Hello');

        $this->assertFalse($result);
    }

    public function test_send_single_sms_returns_false_on_server_error(): void
    {
        Http::fake([
            'sms.mobilesync.co.ke/*' => Http::response([], 500),
        ]);

        $result = $this->service->send('254724336814', 'Hello');

        $this->assertFalse($result);
    }

    public function test_send_single_sms_returns_false_on_network_exception(): void
    {
        Http::fake([
            'sms.mobilesync.co.ke/*' => fn() => throw new \Exception('Connection refused'),
        ]);

        $result = $this->service->send('254724336814', 'Hello');

        $this->assertFalse($result);
    }

    // -------------------------------------------------------------------------
    // Bulk SMS
    // -------------------------------------------------------------------------

    public function test_send_bulk_sms_returns_correct_success_count(): void
    {
        Http::fake([
            'sms.mobilesync.co.ke/*' => Http::response(['status' => 'success'], 200),
        ]);

        $recipients = ['254724336814', '254711223344', '254799887766'];
        $result = $this->service->sendBulk($recipients, 'Your invoice is due');

        $this->assertSame(3, $result['success']);
        $this->assertSame(0, $result['failed']);
    }

    public function test_send_bulk_sms_posts_all_recipients_in_one_request(): void
    {
        Http::fake([
            'sms.mobilesync.co.ke/*' => Http::response(['status' => 'success'], 200),
        ]);

        $recipients = ['254724336814', '254711223344', '254799887766'];
        $this->service->sendBulk($recipients, 'Bulk message');

        Http::assertSentCount(1);

        Http::assertSent(function ($request) use ($recipients) {
            $body    = $request->data();
            $numbers = array_column($body['MessageParameters'], 'Number');
            $texts   = array_unique(array_column($body['MessageParameters'], 'Text'));

            return count($body['MessageParameters']) === 3
                && $numbers === $recipients
                && $texts === ['Bulk message'];
        });
    }

    public function test_send_bulk_sms_returns_failed_count_on_api_error(): void
    {
        Http::fake([
            'sms.mobilesync.co.ke/*' => Http::response([], 500),
        ]);

        $result = $this->service->sendBulk(['254724336814', '254711223344'], 'Hello');

        $this->assertSame(0, $result['success']);
        $this->assertSame(2, $result['failed']);
    }

    public function test_send_bulk_sms_returns_failed_count_on_exception(): void
    {
        Http::fake([
            'sms.mobilesync.co.ke/*' => fn() => throw new \Exception('Timeout'),
        ]);

        $result = $this->service->sendBulk(['254724336814', '254711223344', '254733445566'], 'Hi');

        $this->assertSame(0, $result['success']);
        $this->assertSame(3, $result['failed']);
    }

    // -------------------------------------------------------------------------
    // sendSMS (model-based)
    // -------------------------------------------------------------------------

    public function test_send_sms_model_marks_status_as_sent_on_success(): void
    {
        Http::fake([
            'sms.mobilesync.co.ke/*' => Http::response(['status' => 'success'], 200),
        ]);

        $sms = SMS::factory()->create([
            'recipient' => '254724336814',
            'message'   => 'Payment received',
            'status'    => 'pending',
        ]);

        $result = $this->service->sendSMS($sms);

        $this->assertTrue($result);
        $this->assertEquals('sent', $sms->fresh()->status);
        $this->assertEquals('delivered', $sms->fresh()->delivery_status);
        $this->assertNotNull($sms->fresh()->sent_at);
        $this->assertNull($sms->fresh()->error_message);
    }

    public function test_send_sms_model_marks_status_as_failed_on_error(): void
    {
        Http::fake([
            'sms.mobilesync.co.ke/*' => Http::response([], 500),
        ]);

        $sms = SMS::factory()->create([
            'recipient' => '254724336814',
            'message'   => 'Payment received',
            'status'    => 'pending',
        ]);

        $result = $this->service->sendSMS($sms);

        $this->assertFalse($result);
        $this->assertEquals('failed', $sms->fresh()->status);
        $this->assertEquals('failed', $sms->fresh()->delivery_status);
        $this->assertNull($sms->fresh()->sent_at);
        $this->assertNotNull($sms->fresh()->error_message);
    }
}
