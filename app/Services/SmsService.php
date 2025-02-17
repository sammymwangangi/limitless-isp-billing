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

        $this->at = new AfricasTalking($this->username, $this->apiKey);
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
                $recipient = $result['data']->SMSMessageData->Recipients[0] ?? null;
                
                if ($recipient) {
                    $status = $recipient->status ?? 'Unknown';
                    $statusCode = $recipient->statusCode ?? 'Unknown';
                    
                    Log::info("SMS to {$to} - Status: {$status}", [
                        'messageId' => $recipient->messageId ?? null,
                        'cost' => $recipient->cost ?? null,
                        'status' => $status,
                        'statusCode' => $statusCode,
                        'number' => $to,
                        'message' => $message
                    ]);
                    
                    if (strtolower($status) !== 'success' || (string)$statusCode !== '101') {
                        Log::warning("SMS delivery issue to {$to}", [
                            'messageId' => $recipient->messageId ?? null,
                            'status' => $status,
                            'statusCode' => $statusCode,
                            'reason' => $this->getStatusCodeDescription($statusCode)
                        ]);
                        return false;
                    }
                    
                    return true;
                }
                
                Log::error("SMS response missing recipient data for {$to}", ['result' => $result]);
                return false;
            }

            Log::error("Failed to send SMS to {$to}", [
                'error' => $result['message'] ?? 'Unknown error',
                'result' => $result
            ]);
            return false;
        } catch (\Exception $e) {
            Log::error("SMS sending error: " . $e->getMessage());
            return false;
        }
    }

    protected function getStatusCodeDescription($code)
    {
        $descriptions = [
            '100' => 'Processed',
            '101' => 'Sent',
            '102' => 'Queued',
            '401' => 'RiskHold',
            '402' => 'InvalidSenderId',
            '403' => 'InvalidPhoneNumber',
            '404' => 'UnsupportedNumberType',
            '405' => 'InsufficientBalance',
            '406' => 'UserInBlacklist',
            '407' => 'CouldNotRoute',
            '500' => 'InternalServerError',
            '501' => 'GatewayError',
            '502' => 'RejectedByGateway'
        ];
        
        return $descriptions[$code] ?? 'Unknown Status Code';
    }
}
