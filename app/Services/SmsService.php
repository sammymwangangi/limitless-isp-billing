<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsService
{
    protected $username;
    protected $apiKey;
    protected $senderId;
    protected $baseUrl = 'https://api.africastalking.com/version1/messaging';

    public function __construct()
    {
        $this->username = config('services.africastalking.username');
        $this->apiKey = config('services.africastalking.api_key');
        $this->senderId = config('services.africastalking.sender_id');
    }

    public function send(string $to, string $message)
    {
        try {
            $response = Http::withHeaders([
                'apiKey' => $this->apiKey,
                'Content-Type' => 'application/x-www-form-urlencoded',
                'Accept' => 'application/json',
            ])->asForm()->post($this->baseUrl, [
                'username' => $this->username,
                'to' => $to,
                'message' => $message,
                'from' => $this->senderId,
            ]);

            if ($response->successful()) {
                Log::info("SMS sent successfully to {$to}");
                return true;
            }

            Log::error("Failed to send SMS: " . $response->body());
            return false;
        } catch (\Exception $e) {
            Log::error("SMS sending error: " . $e->getMessage());
            return false;
        }
    }
}
