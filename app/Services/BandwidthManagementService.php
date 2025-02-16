<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Package;
use App\Models\Router;
use App\Models\Subscription;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class BandwidthManagementService
{
    protected $radiusService;
    protected $deviceMonitoringService;

    public function __construct(
        RadiusService $radiusService,
        DeviceMonitoringService $deviceMonitoringService
    ) {
        $this->radiusService = $radiusService;
        $this->deviceMonitoringService = $deviceMonitoringService;
    }

    /**
     * Apply bandwidth limits based on package
     */
    public function applyPackageLimits(Device $device): bool
    {
        try {
            $subscription = $device->customer->subscriptions()
                ->where('status', 'active')
                ->first();

            if (!$subscription) {
                $this->blockDeviceAccess($device, 'No active subscription');
                return false;
            }

            $package = $subscription->package;
            $usage = $this->deviceMonitoringService->getMonthlyUsage($device);

            // Check if usage exceeds package limit
            if ($package->data_cap && $usage > $package->data_cap) {
                return $this->applyThrottling($device, $package->throttle_speed);
            }

            // Apply standard package speeds
            return $this->applyBandwidthLimit(
                $device,
                $package->download_speed,
                $package->upload_speed
            );
        } catch (\Exception $e) {
            Log::error("Failed to apply package limits for device {$device->id}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Apply QoS policies to a device
     */
    public function applyQoSPolicy(Device $device, array $policy): bool
    {
        try {
            $router = $device->router;
            $command = $this->buildQoSCommand($router, $device, $policy);
            
            return $this->executeRouterCommand($router, $command);
        } catch (\Exception $e) {
            Log::error("Failed to apply QoS policy for device {$device->id}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Apply bandwidth throttling to a device
     */
    protected function applyThrottling(Device $device, int $speed): bool
    {
        try {
            $policy = [
                'max_limit' => "{$speed}M/{$speed}M",
                'priority' => 8, // Lower priority for throttled connections
                'burst_limit' => "{$speed}M/{$speed}M",
                'burst_threshold' => "".($speed * 0.8)."M/".($speed * 0.8)."M",
                'burst_time' => '15/15',
            ];

            return $this->applyQoSPolicy($device, $policy);
        } catch (\Exception $e) {
            Log::error("Failed to apply throttling for device {$device->id}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Apply bandwidth limits to a device
     */
    protected function applyBandwidthLimit(Device $device, int $download, int $upload): bool
    {
        try {
            $policy = [
                'max_limit' => "{$download}M/{$upload}M",
                'priority' => 1, // High priority for normal connections
                'burst_limit' => "".($download * 1.2)."M/".($upload * 1.2)."M",
                'burst_threshold' => "".($download * 0.8)."M/".($upload * 0.8)."M",
                'burst_time' => '30/30',
            ];

            return $this->applyQoSPolicy($device, $policy);
        } catch (\Exception $e) {
            Log::error("Failed to apply bandwidth limits for device {$device->id}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Block device access
     */
    protected function blockDeviceAccess(Device $device, string $reason): bool
    {
        try {
            $device->update(['status' => 'blocked', 'block_reason' => $reason]);
            return $this->radiusService->blockDeviceAccess($device);
        } catch (\Exception $e) {
            Log::error("Failed to block device {$device->id}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Build QoS command based on router type
     */
    protected function buildQoSCommand(Router $router, Device $device, array $policy): string
    {
        $target = $device->ip_address;
        
        switch ($router->type) {
            case 'mikrotik':
                return $this->buildMikrotikQoSCommand($target, $policy);
            case 'ubiquiti':
                return $this->buildUbiquitiQoSCommand($target, $policy);
            default:
                throw new \Exception("Unsupported router type: {$router->type}");
        }
    }

    /**
     * Build MikroTik QoS command
     */
    protected function buildMikrotikQoSCommand(string $target, array $policy): string
    {
        return "/queue simple add " .
            "target={$target} " .
            "max-limit={$policy['max_limit']} " .
            "priority={$policy['priority']} " .
            "burst-limit={$policy['burst_limit']} " .
            "burst-threshold={$policy['burst_threshold']} " .
            "burst-time={$policy['burst_time']}";
    }

    /**
     * Build Ubiquiti QoS command
     */
    protected function buildUbiquitiQoSCommand(string $target, array $policy): string
    {
        // Implement Ubiquiti-specific QoS command structure
        return ""; // TODO: Implement
    }

    /**
     * Execute command on router
     */
    protected function executeRouterCommand(Router $router, string $command): bool
    {
        try {
            // TODO: Implement actual router command execution
            Log::info("Executing router command: {$command}");
            return true;
        } catch (\Exception $e) {
            Log::error("Failed to execute router command: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Apply fair usage policy
     */
    public function applyFairUsagePolicy(Router $router): bool
    {
        try {
            $devices = $router->devices()
                ->with(['customer.subscriptions.package'])
                ->where('status', 'active')
                ->get();

            $totalBandwidth = $this->calculateTotalBandwidth($devices);
            $allocations = $this->calculateFairAllocations($devices, $totalBandwidth);

            foreach ($allocations as $deviceId => $allocation) {
                $device = $devices->firstWhere('id', $deviceId);
                $this->applyBandwidthLimit(
                    $device,
                    $allocation['download'],
                    $allocation['upload']
                );
            }

            return true;
        } catch (\Exception $e) {
            Log::error("Failed to apply fair usage policy: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Calculate total available bandwidth
     */
    protected function calculateTotalBandwidth(Collection $devices): array
    {
        $totalDownload = 0;
        $totalUpload = 0;

        foreach ($devices as $device) {
            $package = $device->customer->subscriptions
                ->where('status', 'active')
                ->first()
                ?->package;

            if ($package) {
                $totalDownload += $package->download_speed;
                $totalUpload += $package->upload_speed;
            }
        }

        return [
            'download' => $totalDownload,
            'upload' => $totalUpload,
        ];
    }

    /**
     * Calculate fair bandwidth allocations
     */
    protected function calculateFairAllocations(Collection $devices, array $totalBandwidth): array
    {
        $allocations = [];
        $activeDevices = $devices->count();

        if ($activeDevices === 0) {
            return [];
        }

        foreach ($devices as $device) {
            $package = $device->customer->subscriptions
                ->where('status', 'active')
                ->first()
                ?->package;

            if (!$package) {
                continue;
            }

            // Calculate fair share based on package percentage of total
            $downloadShare = ($package->download_speed / $totalBandwidth['download']) * 100;
            $uploadShare = ($package->upload_speed / $totalBandwidth['upload']) * 100;

            $allocations[$device->id] = [
                'download' => (int) ($totalBandwidth['download'] * ($downloadShare / 100)),
                'upload' => (int) ($totalBandwidth['upload'] * ($uploadShare / 100)),
            ];
        }

        return $allocations;
    }
}
