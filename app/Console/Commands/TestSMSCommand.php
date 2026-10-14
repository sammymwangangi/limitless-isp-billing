<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\SmsService;
use Illuminate\Console\Command;

class TestSmsCommand extends Command
{
    protected $signature = 'sms:test {tenant} {phone}';
    protected $description = 'Test SMS functionality using a tenant\'s configured gateway';

    public function handle()
    {
        $tenant = Tenant::find($this->argument('tenant'));

        if (! $tenant) {
            $this->error("❌ Tenant [{$this->argument('tenant')}] not found!");
            return 1;
        }

        tenancy()->initialize($tenant);

        $phone = $this->argument('phone');

        $this->info("Testing SMS for tenant: {$tenant->id} (provider: " . ($tenant->getSmsProvider() ?? 'none') . ')');
        $this->info("Phone number: {$phone}");

        $message = 'Hello! This is a test message from your ISP Billing System. '
            . 'Current time: ' . now()->format('Y-m-d H:i:s');

        try {
            $result = app(SmsService::class)->send($phone, $message);
        } catch (\App\Exceptions\SmsNotConfiguredException $e) {
            $this->error('❌ ' . $e->getMessage());
            tenancy()->end();

            return 1;
        }

        tenancy()->end();

        if ($result) {
            $this->info('✅ SMS sent successfully!');

            return 0;
        }

        $this->error('❌ Failed to send SMS');

        return 1;
    }
}
