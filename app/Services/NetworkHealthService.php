<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Router;
use App\Models\NetworkHealthLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Collection;

class NetworkHealthService
{
    protected $pingCount = 10;
    protected $pingTimeout = 1;
    protected $alertThresholds = [
        'latency' => 100, // ms
        'packet_loss' => 10, // percentage
        'cpu_load' => 80, // percentage
        'memory_usage' => 80, // percentage
    ];

    /**
     * Monitor network health for a device
     */
    public function monitorDevice(Device $device): array
    {
        try {
            $metrics = [
                'latency' => $this->measureLatency($device->ip_address),
                'packet_loss' => $this->measurePacketLoss($device->ip_address),
                'signal_quality' => $this->getSignalQuality($device),
                'interface_status' => $this->getInterfaceStatus($device),
            ];

            // Log metrics
            NetworkHealthLog::create([
                'device_id' => $device->id,
                'metrics' => $metrics,
                'alerts' => $this->checkAlerts($metrics),
            ]);

            return $metrics;
        } catch (\Exception $e) {
            Log::error("Failed to monitor device {$device->id}: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Measure latency to a host
     */
    protected function measureLatency(string $host): float
    {
        try {
            $output = [];
            $returnVar = 0;
            
            exec("ping -c {$this->pingCount} -W {$this->pingTimeout} {$host} | grep 'avg'", $output, $returnVar);
            
            if ($returnVar !== 0) {
                return -1;
            }

            if (preg_match('/= [\d\.]+\/([\d\.]+)\/[\d\.]+/', $output[0], $matches)) {
                return (float) $matches[1]; // Average latency
            }

            return -1;
        } catch (\Exception $e) {
            Log::error("Failed to measure latency: " . $e->getMessage());
            return -1;
        }
    }

    /**
     * Measure packet loss to a host
     */
    protected function measurePacketLoss(string $host): float
    {
        try {
            $output = [];
            $returnVar = 0;
            
            exec("ping -c {$this->pingCount} -W {$this->pingTimeout} {$host}", $output, $returnVar);
            
            if ($returnVar !== 0) {
                return 100;
            }

            $received = 0;
            foreach ($output as $line) {
                if (strpos($line, 'received') !== false) {
                    if (preg_match('/(\d+) received/', $line, $matches)) {
                        $received = (int) $matches[1];
                        break;
                    }
                }
            }

            return (($this->pingCount - $received) / $this->pingCount) * 100;
        } catch (\Exception $e) {
            Log::error("Failed to measure packet loss: " . $e->getMessage());
            return 100;
        }
    }

    /**
     * Get signal quality for wireless devices
     */
    protected function getSignalQuality(Device $device): ?array
    {
        if ($device->type !== 'wireless') {
            return null;
        }

        try {
            $router = $device->router;
            
            $response = Http::timeout(5)->post("http://{$router->ip_address}:{$router->api_port}/api", [
                'username' => $router->api_username,
                'password' => $router->api_password,
                'command' => '/interface/wireless/registration-table/print',
                'query' => "?mac-address={$device->mac_address}",
            ]);

            if ($response->successful()) {
                $data = $response->json();
                if (!empty($data)) {
                    return [
                        'signal_strength' => $data[0]['signal-strength'] ?? null,
                        'signal_to_noise' => $data[0]['signal-to-noise'] ?? null,
                        'tx_rate' => $data[0]['tx-rate'] ?? null,
                        'rx_rate' => $data[0]['rx-rate'] ?? null,
                    ];
                }
            }

            return null;
        } catch (\Exception $e) {
            Log::error("Failed to get signal quality: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Get interface status
     */
    protected function getInterfaceStatus(Device $device): ?array
    {
        try {
            $router = $device->router;
            
            $response = Http::timeout(5)->post("http://{$router->ip_address}:{$router->api_port}/api", [
                'username' => $router->api_username,
                'password' => $router->api_password,
                'command' => '/interface/print',
                'query' => "?name={$device->username}",
            ]);

            if ($response->successful()) {
                $data = $response->json();
                if (!empty($data)) {
                    return [
                        'status' => $data[0]['running'] ? 'up' : 'down',
                        'speed' => $data[0]['speed'] ?? null,
                        'mtu' => $data[0]['mtu'] ?? null,
                        'tx_bytes' => $data[0]['tx-byte'] ?? 0,
                        'rx_bytes' => $data[0]['rx-byte'] ?? 0,
                    ];
                }
            }

            return null;
        } catch (\Exception $e) {
            Log::error("Failed to get interface status: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Check metrics against alert thresholds
     */
    protected function checkAlerts(array $metrics): array
    {
        $alerts = [];

        if (isset($metrics['latency']) && $metrics['latency'] > $this->alertThresholds['latency']) {
            $alerts[] = [
                'type' => 'high_latency',
                'message' => "High latency detected: {$metrics['latency']}ms",
                'severity' => 'warning'
            ];
        }

        if (isset($metrics['packet_loss']) && $metrics['packet_loss'] > $this->alertThresholds['packet_loss']) {
            $alerts[] = [
                'type' => 'packet_loss',
                'message' => "High packet loss detected: {$metrics['packet_loss']}%",
                'severity' => 'error'
            ];
        }

        if (isset($metrics['signal_quality']['signal_strength']) && 
            $metrics['signal_quality']['signal_strength'] < -80) {
            $alerts[] = [
                'type' => 'poor_signal',
                'message' => "Poor signal strength: {$metrics['signal_quality']['signal_strength']} dBm",
                'severity' => 'warning'
            ];
        }

        return $alerts;
    }

    /**
     * Get network health summary
     */
    public function getNetworkHealthSummary(): array
    {
        $logs = NetworkHealthLog::with('device')
            ->where('created_at', '>=', now()->subHour())
            ->get();

        $summary = [
            'total_devices' => Device::count(),
            'devices_with_issues' => 0,
            'average_latency' => 0,
            'average_packet_loss' => 0,
            'alerts' => [],
        ];

        if ($logs->isNotEmpty()) {
            $summary['average_latency'] = $logs->avg('metrics.latency');
            $summary['average_packet_loss'] = $logs->avg('metrics.packet_loss');
            $summary['devices_with_issues'] = $logs->filter(fn($log) => !empty($log->alerts))->count();
            
            // Group alerts by type
            $summary['alerts'] = $logs->flatMap(function ($log) {
                return collect($log->alerts)->map(function ($alert) use ($log) {
                    $alert['device'] = $log->device->hostname;
                    return $alert;
                });
            })->groupBy('type')->toArray();
        }

        return $summary;
    }
}
