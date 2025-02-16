<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Services\RadiusService;
use Illuminate\Console\Command;

class ManageRateLimits extends Command
{
    protected $signature = 'radius:rate-limits
                          {action : Action to perform (apply-policy|set-bandwidth)}
                          {--device-id= : Device ID to apply limits to}
                          {--policy=standard : Policy type (standard|strict)}
                          {--upload= : Upload speed in Kbps}
                          {--download= : Download speed in Kbps}';

    protected $description = 'Manage rate limiting for devices';

    protected $radiusService;

    public function __construct(RadiusService $radiusService)
    {
        parent::__construct();
        $this->radiusService = $radiusService;
    }

    public function handle()
    {
        $action = $this->argument('action');
        $deviceId = $this->option('device-id');

        if (!$deviceId) {
            $this->error('--device-id is required');
            return 1;
        }

        $device = Device::find($deviceId);
        if (!$device) {
            $this->error("Device not found: {$deviceId}");
            return 1;
        }

        if ($action === 'apply-policy') {
            $this->applyPolicy($device);
        } elseif ($action === 'set-bandwidth') {
            $this->setBandwidth($device);
        } else {
            $this->error("Invalid action. Use 'apply-policy' or 'set-bandwidth'");
            return 1;
        }

        return 0;
    }

    protected function applyPolicy(Device $device)
    {
        $policy = $this->option('policy');
        
        if (!in_array($policy, ['standard', 'strict'])) {
            $this->error("Invalid policy type. Use 'standard' or 'strict'");
            return;
        }

        if ($this->radiusService->applyRateLimitPolicy($device, $policy)) {
            $this->info("Successfully applied {$policy} rate limit policy to {$device->hostname}");
        } else {
            $this->error("Failed to apply rate limit policy to {$device->hostname}");
        }
    }

    protected function setBandwidth(Device $device)
    {
        $upload = $this->option('upload');
        $download = $this->option('download');

        if (!$upload || !$download) {
            $this->error('Both --upload and --download are required for set-bandwidth action');
            return;
        }

        if ($this->radiusService->applyBandwidthLimits($device, (int)$upload, (int)$download)) {
            $this->info("Successfully set bandwidth limits for {$device->hostname}");
            $this->line("Upload: {$upload} Kbps");
            $this->line("Download: {$download} Kbps");
        } else {
            $this->error("Failed to set bandwidth limits for {$device->hostname}");
        }
    }
}
