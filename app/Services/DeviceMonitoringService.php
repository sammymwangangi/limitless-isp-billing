<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Router;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class DeviceMonitoringService
{
    /**
     * Check device online status
     */
    public function checkDeviceStatus(Device $device): bool
    {
        try {
            $router = $device->router;
            
            // Make API request to router to check device status
            $response = Http::timeout(5)->post("http://{$router->ip_address}:{$router->api_port}/api", [
                'username' => $router->api_username,
                'password' => $router->api_password,
                'command' => '/ppp/active/print',
                'query' => "?name={$device->username}",
            ]);

            $isOnline = $response->successful() && !empty($response->json());
            
            // Update device status
            $device->update([
                'last_seen' => $isOnline ? now() : $device->last_seen,
            ]);

            return $isOnline;
        } catch (\Exception $e) {
            Log::error('Failed to check device status: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Get device bandwidth usage
     */
    /**
     * Get device status and details
     */
    public function getDeviceStatus(Device $device): array
    {
        $isOnline = $this->checkDeviceStatus($device);
        $bandwidth = $this->getDeviceBandwidth($device);
        
        return [
            'status' => $device->status,
            'is_online' => $isOnline,
            'bandwidth' => $bandwidth,
            'last_seen' => $device->last_seen,
        ];
    }

    /**
     * Get device bandwidth usage
     */
    /**
     * Get current bandwidth usage for a device
     */
    public function getCurrentBandwidth(Device $device): array
    {
        $bandwidth = $this->getDeviceBandwidth($device);
        return [
            'download' => $bandwidth['download_speed'] ?? 0,
            'upload' => $bandwidth['upload_speed'] ?? 0,
            'total' => ($bandwidth['download_speed'] ?? 0) + ($bandwidth['upload_speed'] ?? 0),
            'unit' => 'Mbps'
        ];
    }

    /**
     * Get current latency for a device
     */
    public function getLatency(Device $device): array
    {
        try {
            $router = $device->router;
            
            // Make API request to router to get ping statistics
            $response = Http::timeout(5)->post("http://{$router->ip_address}:{$router->api_port}/api", [
                'username' => $router->api_username,
                'password' => $router->api_password,
                'command' => '/ping',
                'address' => $device->ip_address,
                'count' => 1
            ]);

            if ($response->successful()) {
                $result = $response->json();
                $latency = isset($result[0]['time']) ? (float) $result[0]['time'] : null;
                
                return [
                    'value' => $latency,
                    'unit' => 'ms',
                    'status' => $latency !== null ? ($latency < 100 ? 'good' : ($latency < 300 ? 'warning' : 'critical')) : 'unknown'
                ];
            }

            return ['value' => null, 'unit' => 'ms', 'status' => 'unknown'];
        } catch (\Exception $e) {
            Log::error('Failed to get device latency: ' . $e->getMessage());
            return ['value' => null, 'unit' => 'ms', 'status' => 'error'];
        }
    }

    /**
     * Get device bandwidth usage
     */
    public function getDeviceBandwidth(Device $device): array
    {
        try {
            $router = $device->router;
            
            // Make API request to router to get bandwidth usage
            $response = Http::timeout(5)->post("http://{$router->ip_address}:{$router->api_port}/api", [
                'username' => $router->api_username,
                'password' => $router->api_password,
                'command' => '/interface/monitor-traffic',
                'interface' => $device->username,
                'once' => '',
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return [
                    'rx_rate' => $data[0]['rx-bits-per-second'] ?? 0,
                    'tx_rate' => $data[0]['tx-bits-per-second'] ?? 0,
                ];
            }

            return ['rx_rate' => 0, 'tx_rate' => 0];
        } catch (\Exception $e) {
            Log::error('Failed to get device bandwidth: ' . $e->getMessage());
            return ['rx_rate' => 0, 'tx_rate' => 0];
        }
    }

    /**
     * Monitor all active devices
     */
    public function monitorActiveDevices(): void
    {
        try {
            $devices = Device::where('status', 'active')->get();

            foreach ($devices as $device) {
                $isOnline = $this->checkDeviceStatus($device);
                
                if ($isOnline) {
                    $bandwidth = $this->getDeviceBandwidth($device);
                    
                    // You could store this data in a monitoring_logs table
                    // or use it for real-time monitoring
                }
            }
        } catch (\Exception $e) {
            Log::error('Failed to monitor active devices: ' . $e->getMessage());
        }
    }

    /**
     * Get device signal strength (for wireless devices)
     */
    public function getDeviceSignal(Device $device): ?int
    {
        try {
            $router = $device->router;
            
            // Make API request to router to get signal strength
            $response = Http::timeout(5)->post("http://{$router->ip_address}:{$router->api_port}/api", [
                'username' => $router->api_username,
                'password' => $router->api_password,
                'command' => '/interface/wireless/registration-table/print',
                'query' => "?mac-address={$device->mac_address}",
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return $data[0]['signal-strength'] ?? null;
            }

            return null;
        } catch (\Exception $e) {
            Log::error('Failed to get device signal: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Get device interface details
     */
    public function getDeviceInterfaces(Device $device): array
    {
        try {
            $router = $device->router;
            
            // Make API request to router to get interface details
            $response = Http::timeout(5)->post("http://{$router->ip_address}:{$router->api_port}/api", [
                'username' => $router->api_username,
                'password' => $router->api_password,
                'command' => '/interface/print',
                'query' => "?running=true",
            ]);

            if ($response->successful()) {
                return $response->json();
            }

            return [];
        } catch (\Exception $e) {
            Log::error('Failed to get device interfaces: ' . $e->getMessage());
            return [];
        }
    }
}
