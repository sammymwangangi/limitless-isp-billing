<?php

namespace App\Services;

use App\Models\Router;
use App\Models\Device;
use App\Models\IpPool;
use App\Models\IpAddress;
use Illuminate\Support\Collection;

class NetworkTopologyService
{
    protected $deviceMonitoringService;
    
    public function __construct(DeviceMonitoringService $deviceMonitoringService)
    {
        $this->deviceMonitoringService = $deviceMonitoringService;
    }

    /**
     * Get the complete network topology data
     */
    public function getTopologyData(): array
    {
        try {
            $routers = Router::with(['devices', 'ipPools.ipAddresses'])->get();
            
            return [
                'nodes' => $this->buildNodes($routers),
                'links' => $this->buildLinks($routers),
                'stats' => $this->getNetworkStats($routers),
            ];
        } catch (\Exception $e) {
            \Log::error('Error getting topology data: ' . $e->getMessage());
            
            // Return empty topology data structure
            return [
                'nodes' => [],
                'links' => [],
                'stats' => [
                    'total_devices' => 0,
                    'active_devices' => 0,
                    'total_routers' => 0,
                    'bandwidth' => ['total' => 0, 'unit' => 'Mbps'],
                    'latency' => ['average' => 0, 'unit' => 'ms'],
                    'ip_utilization' => ['used' => 0, 'total' => 0]
                ]
            ];
        }
    }

    /**
     * Build nodes for the topology visualization
     */
    protected function buildNodes(Collection $routers): array
    {
        $nodes = [];

        // Add router nodes
        foreach ($routers as $router) {
            $nodes[] = [
                'id' => "router_{$router->id}",
                'label' => $router->name,
                'type' => 'router',
                'status' => $router->status,
                'data' => [
                    'ip' => $router->ip_address,
                    'model' => $router->model,
                    'location' => $router->location,
                ],
            ];

            // Add device nodes
            foreach ($router->devices as $device) {
                $status = $this->deviceMonitoringService->getDeviceStatus($device);
                
                $nodes[] = [
                    'id' => "device_{$device->id}",
                    'label' => $device->hostname ?: $device->mac_address,
                    'type' => $device->type,
                    'status' => $status['status'],
                    'data' => [
                        'mac_address' => $device->mac_address,
                        'ip_address' => $device->ip_address,
                        'signal_strength' => $status['signal_strength'] ?? null,
                        'connection_type' => $device->auth_type,
                        'bandwidth_usage' => $status['bandwidth_usage'] ?? null,
                    ],
                ];
            }

            // Add IP pool nodes
            foreach ($router->ipPools as $pool) {
                $nodes[] = [
                    'id' => "pool_{$pool->id}",
                    'label' => $pool->name,
                    'type' => 'ip_pool',
                    'data' => [
                        'network' => $pool->network,
                        'netmask' => $pool->netmask,
                        'gateway' => $pool->gateway,
                        'used_ips' => $pool->ipAddresses()->whereNotNull('device_id')->count(),
                        'total_ips' => $pool->ipAddresses()->count(),
                    ],
                ];
            }
        }

        return $nodes;
    }

    /**
     * Build links between nodes for the topology visualization
     */
    protected function buildLinks(Collection $routers): array
    {
        $links = [];

        foreach ($routers as $router) {
            // Link devices to router
            foreach ($router->devices as $device) {
                $links[] = [
                    'source' => "router_{$router->id}",
                    'target' => "device_{$device->id}",
                    'type' => $device->auth_type,
                    'data' => [
                        'bandwidth' => $this->deviceMonitoringService->getCurrentBandwidth($device),
                        'latency' => $this->deviceMonitoringService->getLatency($device),
                    ],
                ];
            }

            // Link IP pools to router
            foreach ($router->ipPools as $pool) {
                $links[] = [
                    'source' => "router_{$router->id}",
                    'target' => "pool_{$pool->id}",
                    'type' => 'network',
                ];
            }
        }

        return $links;
    }

    /**
     * Get overall network statistics
     */
    protected function getNetworkStats(Collection $routers): array
    {
        $totalDevices = Device::count();
        $activeDevices = Device::where('status', 'active')->count();
        $totalBandwidth = 0;
        $totalLatency = 0;
        $deviceCount = 0;
        $activeDevices = 0;

        foreach ($routers as $router) {
            foreach ($router->devices as $device) {
                $bandwidth = $this->deviceMonitoringService->getCurrentBandwidth($device);
                $latency = $this->deviceMonitoringService->getLatency($device);
                
                if ($bandwidth && isset($bandwidth['total'])) {
                    $totalBandwidth += $bandwidth['total'];
                    $activeDevices++;
                }
                
                if ($latency && isset($latency['value'])) {
                    $totalLatency += $latency['value'];
                    $deviceCount++;
                }
            }
        }

        return [
            'total_devices' => $totalDevices,
            'active_devices' => $activeDevices,
            'total_routers' => $routers->count(),
            'bandwidth' => [
                'total' => round($totalBandwidth, 2),
                'unit' => 'Mbps'
            ],
            'latency' => [
                'average' => $deviceCount ? round($totalLatency / $deviceCount, 2) : 0,
                'unit' => 'ms'
            ],
            'ip_utilization' => [
                'used' => IpAddress::whereNotNull('device_id')->count(),
                'total' => IpAddress::count(),
            ],
        ];
    }

    /**
     * Get real-time updates for the topology
     */
    public function getTopologyUpdates(): array
    {
        $devices = Device::with('router')->get();
        $updates = [];

        foreach ($devices as $device) {
            $status = $this->deviceMonitoringService->getDeviceStatus($device);
            $bandwidth = $this->deviceMonitoringService->getCurrentBandwidth($device);
            $latency = $this->deviceMonitoringService->getLatency($device);

            $updates["device_{$device->id}"] = [
                'status' => $status['status'],
                'signal_strength' => $status['signal_strength'] ?? null,
                'bandwidth_usage' => $bandwidth,
                'latency' => $latency,
            ];
        }

        return $updates;
    }
}
