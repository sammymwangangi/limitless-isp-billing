<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Services\BandwidthManagementService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ApplyBandwidthRules extends Command
{
    protected $signature = 'bandwidth:apply-rules {--device-id= : Apply rules to a specific device}';
    protected $description = 'Apply bandwidth management rules to devices';

    protected $bandwidthManagementService;

    public function __construct(BandwidthManagementService $bandwidthManagementService)
    {
        parent::__construct();
        $this->bandwidthManagementService = $bandwidthManagementService;
    }

    public function handle()
    {
        $deviceId = $this->option('device-id');

        if ($deviceId) {
            $this->applyToDevice($deviceId);
        } else {
            $this->applyToAllDevices();
        }
    }

    protected function applyToDevice(int $deviceId)
    {
        $device = Device::find($deviceId);

        if (!$device) {
            $this->error("Device not found: {$deviceId}");
            return;
        }

        $this->info("Applying bandwidth rules to device: {$device->hostname}");
        
        try {
            $result = $this->bandwidthManagementService->applyPackageLimits($device);
            
            if ($result) {
                $this->info('Successfully applied bandwidth rules');
            } else {
                $this->error('Failed to apply bandwidth rules');
            }
        } catch (\Exception $e) {
            $this->error("Error: {$e->getMessage()}");
            Log::error("Failed to apply bandwidth rules to device {$deviceId}: " . $e->getMessage());
        }
    }

    protected function applyToAllDevices()
    {
        $this->info('Applying bandwidth rules to all active devices...');
        
        $devices = Device::where('status', 'active')->get();
        $success = 0;
        $failed = 0;

        foreach ($devices as $device) {
            $this->line("Processing device: {$device->hostname}");
            
            try {
                $result = $this->bandwidthManagementService->applyPackageLimits($device);
                
                if ($result) {
                    $success++;
                } else {
                    $failed++;
                }
            } catch (\Exception $e) {
                $failed++;
                Log::error("Failed to apply bandwidth rules to device {$device->id}: " . $e->getMessage());
            }
        }

        $this->info("Completed processing {$devices->count()} devices:");
        $this->info("Success: {$success}");
        $this->info("Failed: {$failed}");
    }
}
