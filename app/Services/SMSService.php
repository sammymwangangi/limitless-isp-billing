<?php

namespace App\Services;

use App\Models\SMS;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsService
{
    protected string $endpoint = 'https://sms.mobilesync.co.ke/v1/sms/SendBulkSMS';

    protected string $apiKey;
    protected string $senderId;
    protected string $clientId;

    public function __construct()
    {
        $this->apiKey   = config('services.mobilesync.api_key');
        $this->senderId = config('services.mobilesync.sender_id');
        $this->clientId = config('services.mobilesync.client_id');
    }

    /**
     * Send SMS from a model record and update its status.
     */
    public function sendSMS(SMS $sms): bool
    {
        $success = $this->send($sms->recipient, $sms->message);

        $sms->update([
            'status'          => $success ? 'sent' : 'failed',
            'delivery_status' => $success ? 'delivered' : 'failed',
            'sent_at'         => $success ? now() : null,
            'error_message'   => $success ? null : 'MobileSync API error',
        ]);

        return $success;
    }

    /**
     * Send a single SMS message.
     */
    public function send(string $to, string $message): bool
    {
        $result = $this->dispatch([['Number' => $to, 'Text' => $message]]);

        return $result['success'] > 0;
    }

    /**
     * Send the same message to multiple recipients.
     *
     * @param  string[]  $recipients  Phone numbers in international format (e.g. 254XXXXXXXXX)
     * @return array{success: int, failed: int}
     */
    public function sendBulk(array $recipients, string $message): array
    {
        $parameters = array_map(
            fn(string $number) => ['Number' => $number, 'Text' => $message],
            $recipients
        );

        return $this->dispatch($parameters);
    }

    /**
     * @param  array<int, array{Number: string, Text: string}>  $messageParameters
     * @return array{success: int, failed: int}
     */
    protected function dispatch(array $messageParameters): array
    {
        $count = count($messageParameters);

        try {
            $response = Http::post($this->endpoint, [
                'SenderId'          => $this->senderId,
                'MessageParameters' => $messageParameters,
                'ApiKey'            => $this->apiKey,
                'ClientId'          => $this->clientId,
            ]);

            if (! $response->successful()) {
                Log::error('MobileSync SMS API error', [
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);

                return ['success' => 0, 'failed' => $count];
            }

            Log::info('MobileSync SMS dispatched', [
                'recipients' => $count,
                'response'   => $response->json(),
            ]);

            return ['success' => $count, 'failed' => 0];

        } catch (\Exception $e) {
            Log::error('MobileSync SMS exception: ' . $e->getMessage());

            return ['success' => 0, 'failed' => $count];
        }
    }
}
