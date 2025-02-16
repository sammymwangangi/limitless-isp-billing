<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Device;
use App\Models\Router;
use App\Models\IpPool;
use App\Models\IpAddress;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

class NetworkManagementService
{
    protected $radiusService;

    public function __construct(RadiusService $radiusService)
    {
        $this->radiusService = $radiusService;
    }

    /**
     * Add or update a router
     */
    public function manageRouter(array $data, ?Router $router = null): Router
    {
        try {
            // Test router connection before saving
            $response = Http::timeout(5)->post("http://{$data['ip_address']}:{$data['api_port']}/api", [
                'username' => $data['api_username'],
                'password' => $data['api_password'],
            ]);

            if (!$response->successful()) {
                throw new \Exception('Could not connect to router');
            }

            return Router::updateOrCreate(
                ['id' => $router?->id],
                $data
            );
        } catch (\Exception $e) {
            Log::error('Failed to manage router: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Add or update a device
     */
    public function manageDevice(array $data, ?Device $device = null): Device
    {
        try {
            $device = Device::updateOrCreate(
                ['id' => $device?->id],
                $data
            );

            // Sync device credentials with RADIUS
            $this->radiusService->syncDeviceCredentials($device);

            return $device;
        } catch (\Exception $e) {
            Log::error('Failed to manage device: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Manage IP pool
     */
    public function manageIpPool(array $data, ?IpPool $ipPool = null): IpPool
    {
        try {
            $ipPool = IpPool::updateOrCreate(
                ['id' => $ipPool?->id],
                $data
            );

            // Generate IP addresses if new pool
            if (!$ipPool->wasRecentlyCreated) {
                $this->generateIpAddresses($ipPool);
            }

            return $ipPool;
        } catch (\Exception $e) {
            Log::error('Failed to manage IP pool: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Generate IP addresses for a pool
     */
    protected function generateIpAddresses(IpPool $ipPool): void
    {
        try {
            $start = ip2long($ipPool->range_start);
            $end = ip2long($ipPool->range_end);

            for ($ip = $start; $ip <= $end; $ip++) {
                IpAddress::updateOrCreate(
                    [
                        'ip_pool_id' => $ipPool->id,
                        'address' => long2ip($ip),
                    ],
                    [
                        'type' => $ipPool->type,
                        'status' => 'available',
                    ]
                );
            }
        } catch (\Exception $e) {
            Log::error('Failed to generate IP addresses: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Assign IP to device
     */
    public function assignIpToDevice(Device $device, ?string $specificIp = null): ?IpAddress
    {
        try {
            // If specific IP requested, try to assign it
            if ($specificIp) {
                $ipAddress = IpAddress::where('address', $specificIp)
                    ->where('status', 'available')
                    ->first();

                if (!$ipAddress) {
                    throw new \Exception('Requested IP address not available');
                }
            } else {
                // Find available IP from pool
                $ipAddress = IpAddress::where('status', 'available')
                    ->whereHas('ipPool', function ($query) use ($device) {
                        $query->where('router_id', $device->router_id);
                    })
                    ->first();
            }

            if (!$ipAddress) {
                throw new \Exception('No available IP addresses');
            }

            $ipAddress->update([
                'device_id' => $device->id,
                'status' => 'assigned',
                'lease_start' => now(),
                'lease_end' => now()->addDay(),
            ]);

            return $ipAddress;
        } catch (\Exception $e) {
            Log::error('Failed to assign IP to device: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Update device status
     */
    public function updateDeviceStatus(Device $device, string $status): void
    {
        try {
            $device->update(['status' => $status]);

            // Sync with RADIUS based on status
            if ($status === 'suspended' || $status === 'blacklisted') {
                $this->radiusService->blockDeviceAccess($device);
            } else if ($status === 'active') {
                $this->radiusService->unblockDeviceAccess($device);
            }
        } catch (\Exception $e) {
            Log::error('Failed to update device status: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Handle service expiry
     */
    public function handleServiceExpiry(): void
    {
        try {
            $expiredDevices = Device::whereHas('customer', function ($query) {
                $query->whereHas('subscriptions', function ($query) {
                    $query->where('status', 'expired')
                        ->orWhere('end_date', '<', now());
                });
            })->get();

            foreach ($expiredDevices as $device) {
                $this->updateDeviceStatus($device, 'suspended');
            }
        } catch (\Exception $e) {
            Log::error('Failed to handle service expiry: ' . $e->getMessage());
            throw $e;
        }
    }
}
