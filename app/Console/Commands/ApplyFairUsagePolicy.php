<?php

namespace App\Console\Commands;

use App\Models\Router;
use App\Services\BandwidthManagementService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ApplyFairUsagePolicy extends Command
{
    protected $signature = 'bandwidth:fair-usage {--router-id= : Apply fair usage policy to a specific router}';
    protected $description = 'Apply fair usage policy to manage bandwidth allocation';

    protected $bandwidthManagementService;

    public function __construct(BandwidthManagementService $bandwidthManagementService)
    {
        parent::__construct();
        $this->bandwidthManagementService = $bandwidthManagementService;
    }

    public function handle()
    {
        $routerId = $this->option('router-id');

        if ($routerId) {
            $this->applyToRouter($routerId);
        } else {
            $this->applyToAllRouters();
        }
    }

    protected function applyToRouter(int $routerId)
    {
        $router = Router::find($routerId);

        if (!$router) {
            $this->error("Router not found: {$routerId}");
            return;
        }

        $this->info("Applying fair usage policy to router: {$router->name}");
        
        try {
            $result = $this->bandwidthManagementService->applyFairUsagePolicy($router);
            
            if ($result) {
                $this->info('Successfully applied fair usage policy');
            } else {
                $this->error('Failed to apply fair usage policy');
            }
        } catch (\Exception $e) {
            $this->error("Error: {$e->getMessage()}");
            Log::error("Failed to apply fair usage policy to router {$routerId}: " . $e->getMessage());
        }
    }

    protected function applyToAllRouters()
    {
        $this->info('Applying fair usage policy to all active routers...');
        
        $routers = Router::where('status', 'active')->get();
        $success = 0;
        $failed = 0;

        foreach ($routers as $router) {
            $this->line("Processing router: {$router->name}");
            
            try {
                $result = $this->bandwidthManagementService->applyFairUsagePolicy($router);
                
                if ($result) {
                    $success++;
                } else {
                    $failed++;
                }
            } catch (\Exception $e) {
                $failed++;
                Log::error("Failed to apply fair usage policy to router {$router->id}: " . $e->getMessage());
            }
        }

        $this->info("Completed processing {$routers->count()} routers:");
        $this->info("Success: {$success}");
        $this->info("Failed: {$failed}");
    }
}
