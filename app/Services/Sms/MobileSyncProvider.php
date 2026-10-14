<?php

namespace App\Services\Sms;

use App\Services\Sms\Contracts\SmsProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * MobileSync bulk SMS gateway (https://sms.mobilesync.co.ke), scoped to one
 * tenant's API key, Sender ID and Client ID.
 */
class MobileSyncProvider implements SmsProvider
{
    protected string $endpoint = 'https://sms.mobilesync.co.ke/v1/sms/SendBulkSMS';

    public function __construct(
        protected string $apiKey,
        protected string $senderId,
        protected string $clientId,
    ) {}

    public function send(string $to, string $message): bool
    {
        return $this->sendBulk([$to], $message)['success'] > 0;
    }

    public function sendBulk(array $recipients, string $message): array
    {
        $parameters = array_map(
            fn (string $number) => ['Number' => $number, 'Text' => $message],
            array_values($recipients),
        );

        $count = count($parameters);

        try {
            $response = Http::withOptions([
                'curl' => [
                    CURLOPT_SSL_VERIFYHOST => false,
                    CURLOPT_SSL_VERIFYPEER => false,
                ],
            ])->post($this->endpoint, [
                'SenderId'          => $this->senderId,
                'MessageParameters' => $parameters,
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
                'sender_id'  => $this->senderId,
            ]);

            return ['success' => $count, 'failed' => 0];
        } catch (\Throwable $e) {
            Log::error('MobileSync SMS exception: ' . $e->getMessage());

            return ['success' => 0, 'failed' => $count];
        }
    }
}
