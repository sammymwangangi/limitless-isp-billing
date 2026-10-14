<?php

namespace App\Console\Commands;

use App\Services\Billing\TenantBillingService;
use Illuminate\Console\Command;

class BillTenants extends Command
{
    protected $signature = 'tenants:bill';

    protected $description = 'Raise platform setup/subscription invoices and suspend tenants past grace';

    public function handle(TenantBillingService $billing): int
    {
        $result = $billing->runBilling();

        $this->info(sprintf(
            'Billing run complete: %d invoices raised, %d overdue, %d tenants suspended.',
            $result['invoiced'],
            $result['overdue'],
            $result['suspended'],
        ));

        return self::SUCCESS;
    }
}
