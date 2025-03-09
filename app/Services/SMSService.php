<?php

namespace App\Services;

use App\Models\SMS;
use App\Models\Customer;
use AfricasTalking\SDK\AfricasTalking;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class SMSService
{
    protected $africastalking;
    protected $username;
    protected $apiKey;
    protected $senderId;
    protected $at;

    public function __construct()
    {
        $this->username = config('services.africastalking.username') ?? env('AT_USERNAME');
        $this->apiKey = config('services.africastalking.api_key') ?? env('AT_API_KEY');
        $this->senderId = config('services.africastalking.sender_id') ?? env('AT_SENDER_ID');

        if (empty($this->username) || empty($this->apiKey)) {
            throw new \RuntimeException('AfricasTalking credentials not configured. Please set AT_USERNAME and AT_API_KEY in your .env file.');
        }

        $this->at = new AfricasTalking($this->username, $this->apiKey);
    }

    public function sendSMS(SMS $sms): bool
    {
        try {
            $options = [
                'to' => $sms->recipient,
                'message' => $sms->message,
            ];

            // Only add sender ID if not in sandbox mode
            if ($this->username !== 'sandbox' && $this->senderId) {
                $options['from'] = $this->senderId;
            }

            $result = $this->at->sms()->send($options);

            if ($result['status'] === 'success') {
                $recipient = $result['data']->SMSMessageData->Recipients[0] ?? null;
                
                if ($recipient) {
                    $status = $recipient->status ?? 'Unknown';
                    $statusCode = $recipient->statusCode ?? 'Unknown';
                    $isSandbox = $this->username === 'sandbox';
                    
                    Log::info("SMS to {$sms->recipient} - Status: {$status}", [
                        'messageId' => $recipient->messageId ?? null,
                        'cost' => $recipient->cost ?? null,
                        'status' => $status,
                        'statusCode' => $statusCode,
                        'number' => $sms->recipient,
                        'message' => $sms->message,
                        'sandbox' => $isSandbox
                    ]);
                    
                    if ((string)$statusCode !== '101') {
                        Log::warning("SMS delivery issue to {$sms->recipient}", [
                            'messageId' => $recipient->messageId ?? null,
                            'status' => $status,
                            'statusCode' => $statusCode,
                            'reason' => $this->getStatusCodeDescription($statusCode)
                        ]);

                        $sms->update([
                            'status' => 'failed',
                            'message_id' => $recipient->messageId ?? null,
                            'delivery_status' => $status,
                            'error_message' => $this->getStatusCodeDescription($statusCode),
                            'sent_at' => now(),
                        ]);
                        return false;
                    }
                    
                    // In sandbox, mark as pending since delivery status may not be accurate
                    $sms->update([
                        'status' => $isSandbox ? 'pending' : 'sent',
                        'message_id' => $recipient->messageId ?? null,
                        'delivery_status' => $status,
                        'sent_at' => now(),
                        'error_message' => $isSandbox ? 'Message sent in sandbox mode - delivery status may not be accurate' : null
                    ]);
                    return true;
                }
                
                Log::error("SMS response missing recipient data for {$sms->recipient}", ['result' => $result]);
                $sms->update([
                    'status' => 'failed',
                    'error_message' => 'SMS response missing recipient data',
                ]);
                return false;
            }

            Log::error("Failed to send SMS to {$sms->recipient}", [
                'error' => $result['message'] ?? 'Unknown error',
                'result' => $result
            ]);
            $sms->update([
                'status' => 'failed',
                'error_message' => $result['message'] ?? 'Unknown error',
            ]);
            return false;
        } catch (\Exception $e) {
            Log::error("SMS sending error: " . $e->getMessage());
            $sms->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);
            return false;
        }
    }

    public function sendBulkSMS(Collection $customers, string $message): array
    {
        $results = [
            'success' => 0,
            'failed' => 0,
            'messages' => [],
        ];

        foreach ($customers as $customer) {
            $sms = SMS::create([
                'customer_id' => $customer->id,
                'message' => $message,
                'recipient' => $customer->phone,
                'type' => 'bulk',
                'status' => 'pending',
            ]);

            if ($this->sendSMS($sms)) {
                $results['success']++;
            } else {
                $results['failed']++;
            }
            $results['messages'][] = $sms;
        }

        return $results;
    }

    public function sendPaymentReminder(Customer $customer, float $amount, string $dueDate): SMS
    {
        $message = "Dear {$customer->name}, your payment of KES {$amount} is due on {$dueDate}. Please make payment to avoid service interruption.";
        
        $sms = SMS::create([
            'customer_id' => $customer->id,
            'message' => $message,
            'recipient' => $customer->phone,
            'type' => 'payment_reminder',
            'status' => 'pending',
        ]);

        $this->sendSMS($sms);
        return $sms;
    }

    public function sendDisconnectionNotice(Customer $customer): SMS
    {
        $message = "Dear {$customer->name}, your service will be disconnected due to non-payment. Please make payment immediately to avoid interruption.";
        
        $sms = SMS::create([
            'customer_id' => $customer->id,
            'message' => $message,
            'recipient' => $customer->phone,
            'type' => 'disconnection_notice',
            'status' => 'pending',
        ]);

        $this->sendSMS($sms);
        return $sms;
    }

    public function sendPaymentConfirmation(Customer $customer, float $amount, string $reference): SMS
    {
        $message = "Dear {$customer->name}, we have received your payment of KES {$amount}. Reference: {$reference}. Thank you for choosing us.";
        
        $sms = SMS::create([
            'customer_id' => $customer->id,
            'message' => $message,
            'recipient' => $customer->phone,
            'type' => 'payment_confirmation',
            'status' => 'pending',
        ]);

        $this->sendSMS($sms);
        return $sms;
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
        
        return $descriptions[$code] ?? "Unknown Status Code: {$code}";
    }
}
