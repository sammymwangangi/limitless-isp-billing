<?php

namespace App\Services\Sms;

use App\Services\Sms\Contracts\SmsProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Africa's Talking SMS gateway, scoped to one tenant's username, API key and
 * registered Sender ID / short code. A username of "sandbox" targets the AT
 * sandbox environment.
 */
class AfricasTalkingProvider implements SmsProvider
{
    public function __construct(
        protected string $username,
        protected string $apiKey,
        protected string $senderId,
    ) {}

    protected function endpoint(): string
    {
        return $this->baseUrl() . '/version1/messaging';
    }

    protected function baseUrl(): string
    {
        return $this->username === 'sandbox'
            ? 'https://api.sandbox.africastalking.com'
            : 'https://api.africastalking.com';
    }

    /**
     * Current account credit balance (e.g. "KES 1,234.56"), cached for 5 minutes.
     * Returns null if the balance cannot be read — callers should degrade gracefully.
     */
    public function creditBalance(): ?string
    {
        $cacheKey = 'sms_balance:at:' . md5($this->username . '|' . $this->baseUrl());

        return Cache::remember($cacheKey, now()->addMinutes(5), function () {
            try {
                $response = Http::withHeaders(['apiKey' => $this->apiKey, 'Accept' => 'application/json'])
                    ->get($this->baseUrl() . '/version1/user', ['username' => $this->username]);

                if (! $response->successful()) {
                    return null;
                }

                return data_get($response->json(), 'UserData.balance');
            } catch (\Throwable $e) {
                Log::warning('Africa\'s Talking balance check failed: ' . $e->getMessage());

                return null;
            }
        });
    }

    public function send(string $to, string $message): bool
    {
        return $this->sendBulk([$to], $message)['success'] > 0;
    }

    public function sendBulk(array $recipients, string $message): array
    {
        $recipients = array_values($recipients);
        $count = count($recipients);

        try {
            $response = Http::asForm()
                ->withHeaders([
                    'apiKey' => $this->apiKey,
                    'Accept' => 'application/json',
                ])
                ->post($this->endpoint(), [
                    'username' => $this->username,
                    'to'       => implode(',', $recipients),
                    'message'  => $message,
                    'from'     => $this->senderId,
                ]);

            if (! $response->successful()) {
                Log::error('Africa\'s Talking SMS API error', [
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);

                return ['success' => 0, 'failed' => $count];
            }

            // Each recipient carries its own status; only "Success" counts.
            $accepted = collect(data_get($response->json(), 'SMSMessageData.Recipients', []))
                ->where('status', 'Success')
                ->count();

            Log::info('Africa\'s Talking SMS dispatched', [
                'recipients' => $count,
                'accepted'   => $accepted,
                'sender_id'  => $this->senderId,
            ]);

            return ['success' => $accepted, 'failed' => $count - $accepted];
        } catch (\Throwable $e) {
            Log::error('Africa\'s Talking SMS exception: ' . $e->getMessage());

            return ['success' => 0, 'failed' => $count];
        }
    }
}
