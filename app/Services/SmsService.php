<?php

namespace App\Services;

use AfricasTalking\SDK\AfricasTalking;
use Illuminate\Support\Facades\Log;

class SmsService
{
    protected $username;
    protected $apiKey;
    protected $senderId;
    protected $at;

    public function __construct()
    {
        $this->username = config('services.africastalking.username');
        $this->apiKey = config('services.africastalking.api_key');
        $this->senderId = config('services.africastalking.sender_id');

        $this->at = new AfricasTalking($this->username, $this->apiKey, [
            'environment' => 'sandbox'
        ]);
    }

    public function send(string $to, string $message)
    {
        try {
            $sms = $this->at->sms();
            $options = [
                'to' => $to,
                'message' => $message,
            ];

            // Only add sender ID if not in sandbox mode
            if ($this->username !== 'sandbox' && $this->senderId) {
                $options['from'] = $this->senderId;
            }

            $result = $sms->send($options);

            if ($result['status'] === 'success') {
                Log::info("SMS sent successfully to {$to}", [
                    'messageId' => $result['data']->SMSMessageData->Recipients[0]->messageId ?? null,
                    'cost' => $result['data']->SMSMessageData->Recipients[0]->cost ?? null
                ]);
                return true;
            }

            Log::error("Failed to send SMS", ['result' => $result]);
            return false;
        } catch (\Exception $e) {
            Log::error("SMS sending error: " . $e->getMessage());
            return false;
        }
    }
}
