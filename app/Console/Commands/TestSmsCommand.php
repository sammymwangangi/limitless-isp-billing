<?php

namespace App\Console\Commands;

use App\Services\SmsService;
use Illuminate\Console\Command;

class TestSmsCommand extends Command
{
    protected $signature = 'sms:test {phone}';
    protected $description = 'Test SMS functionality using Africa\'s Talking';

    protected $smsService;

    public function __construct(SmsService $smsService)
    {
        parent::__construct();
        $this->smsService = $smsService;
    }

    public function handle()
    {
        $phone = $this->argument('phone');

        $this->info("Testing SMS functionality...");
        $this->info("Phone number: {$phone}");

        // Send test message
        $message = "Hello! This is a test message from your ISP Billing System. " . 
                  "Current time: " . now()->format('Y-m-d H:i:s');

        $this->info("Sending message: {$message}");

        $result = $this->smsService->send($phone, $message);

        if ($result) {
            $this->info("✅ SMS sent successfully!");
        } else {
            $this->error("❌ Failed to send SMS");
        }
    }
}
