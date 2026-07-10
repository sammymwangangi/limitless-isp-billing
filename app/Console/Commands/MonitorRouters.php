<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\RouterHealthService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class MonitorRouters extends Command
{
    protected $signature = 'network:monitor-routers {--tenant= : Restrict to a single tenant id}';

    protected $description = 'Probe each tenant\'s routers and update their reachability status';

    public function handle(): int
    {
        $tenants = $this->option('tenant')
            ? Tenant::where('id', $this->option('tenant'))->get()
            : Tenant::all();

        foreach ($tenants as $tenant) {
            tenancy()->initialize($tenant);

            try {
                $checked = app(RouterHealthService::class)->refreshStatuses();
                $this->line("Tenant {$tenant->id}: {$checked} routers checked");
            } catch (\Throwable $e) {
                Log::error('Router monitoring failed', ['tenant' => $tenant->id, 'error' => $e->getMessage()]);
                $this->error("Tenant {$tenant->id}: {$e->getMessage()}");
            } finally {
                tenancy()->end();
            }
        }

        return self::SUCCESS;
    }
}
