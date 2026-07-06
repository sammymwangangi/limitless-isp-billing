<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\Billing\SubscriptionRenewalService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ProcessSubscriptionRenewals extends Command
{
    protected $signature = 'subscriptions:process-renewals
                            {--tenant= : Restrict the run to a single tenant id}';

    protected $description = 'Send renewal reminders and transition due subscriptions to payment for every tenant';

    public function handle(): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::all();

        if ($tenants->isEmpty()) {
            $this->warn('No tenants to process.');

            return self::SUCCESS;
        }

        $totals = ['reminders' => 0, 'renewals' => 0];

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);

            try {
                // Resolve fresh inside tenant context so the tenant-scoped SMS
                // and payment gateways bind to THIS tenant.
                $result = app(SubscriptionRenewalService::class)->process();

                $totals['reminders'] += $result['reminders'];
                $totals['renewals']  += $result['renewals'];

                $this->line("Tenant {$tenant->id}: {$result['reminders']} reminders, {$result['renewals']} renewals");
            } catch (\Throwable $e) {
                Log::error('Renewal processing failed for tenant', [
                    'tenant' => $tenant->id,
                    'error'  => $e->getMessage(),
                ]);

                $this->error("Tenant {$tenant->id}: {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        $this->info("Done. {$totals['reminders']} reminders sent, {$totals['renewals']} renewals processed.");

        return self::SUCCESS;
    }
}
