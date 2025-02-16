<?php

namespace App\Console\Commands;

use App\Services\NetworkManagementService;
use Illuminate\Console\Command;

class CheckServiceExpiry extends Command
{
    protected $signature = 'network:check-expiry';
    protected $description = 'Check and handle expired services';

    public function handle(NetworkManagementService $networkService): int
    {
        $this->info('Checking for expired services...');
        
        try {
            $networkService->handleServiceExpiry();
            $this->info('Service expiry check completed successfully.');
            return self::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Failed to check service expiry: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
