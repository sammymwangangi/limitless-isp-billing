<?php

namespace App\Console\Commands;

use App\Models\SMS;
use App\Services\SMSService;
use Illuminate\Console\Command;

class TestSMSCommand extends Command
{
    protected $signature = 'sms:test {phone}';
    protected $description = 'Send a test SMS to verify the AfricasTalking integration';

    public function handle()
    {
        $phone = $this->argument('phone');
        
        // Create an SMS record
        $sms = SMS::create([
            'message' => 'Hello! This is a test message from your ISP Billing System. Current time: ' . now(),
            'recipient' => $phone,
            'type' => 'test',
            'status' => 'pending',
        ]);

        // Send the SMS
        $smsService = new SMSService();
        $result = $smsService->sendSMS($sms);

        if ($result) {
            $this->info('Test SMS sent successfully!');
            $this->info('Message ID: ' . $sms->message_id);
            $this->info('Status: ' . $sms->delivery_status);
        } else {
            $this->error('Failed to send test SMS');
            $this->error('Error: ' . $sms->error_message);
        }
    }
}
