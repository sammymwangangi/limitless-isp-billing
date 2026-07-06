<?php

namespace App\Console\Commands;

use App\Exceptions\DarajaNotConfiguredException;
use App\Models\Tenant;
use App\Services\PaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class RegisterC2bUrls extends Command
{
    protected $signature = 'mpesa:register-c2b-urls
                            {--tenant= : Restrict to a single tenant id}';

    protected $description = 'Register each tenant\'s C2B validation/confirmation URLs with Safaricom';

    public function handle(): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::all();

        if ($tenants->isEmpty()) {
            $this->warn('No tenants to process.');

            return self::SUCCESS;
        }

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);

            try {
                $result = app(PaymentService::class)->registerC2bUrls();

                $result['success']
                    ? $this->info("Tenant {$tenant->id}: URLs registered")
                    : $this->error("Tenant {$tenant->id}: " . ($result['message'] ?? 'registration failed'));
            } catch (DarajaNotConfiguredException) {
                $this->line("Tenant {$tenant->id}: skipped (Daraja not configured)");
            } catch (\Throwable $e) {
                Log::error('C2B URL registration failed', ['tenant' => $tenant->id, 'error' => $e->getMessage()]);
                $this->error("Tenant {$tenant->id}: {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        return self::SUCCESS;
    }
}
