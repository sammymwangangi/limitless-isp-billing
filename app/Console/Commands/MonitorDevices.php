<?php

namespace App\Console\Commands;

use App\Services\DeviceMonitoringService;
use Illuminate\Console\Command;

class MonitorDevices extends Command
{
    protected $signature = 'network:monitor-devices';
    protected $description = 'Monitor all active network devices';

    public function handle(DeviceMonitoringService $monitoringService): int
    {
        $this->info('Starting device monitoring...');
        
        try {
            $monitoringService->monitorActiveDevices();
            $this->info('Device monitoring completed successfully.');
            return self::SUCCESS;
        } catch (\Exception $e) {
            $this->error('Failed to monitor devices: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
