<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Services\NetworkHealthService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class MonitorNetworkHealth extends Command
{
    protected $signature = 'network:monitor-health
                          {--device-id= : Monitor specific device}';

    protected $description = 'Monitor network health metrics';

    protected $networkHealthService;

    public function __construct(NetworkHealthService $networkHealthService)
    {
        parent::__construct();
        $this->networkHealthService = $networkHealthService;
    }

    public function handle()
    {
        $deviceId = $this->option('device-id');

        if ($deviceId) {
            $this->monitorDevice($deviceId);
        } else {
            $this->monitorAllDevices();
        }

        // Show network health summary
        $this->showSummary();
    }

    protected function monitorDevice(int $deviceId)
    {
        $device = Device::find($deviceId);

        if (!$device) {
            $this->error("Device not found: {$deviceId}");
            return;
        }

        $this->info("Monitoring device: {$device->hostname}");
        $metrics = $this->networkHealthService->monitorDevice($device);

        if (empty($metrics)) {
            $this->error("Failed to get metrics for device: {$device->hostname}");
            return;
        }

        $this->displayMetrics($device, $metrics);
    }

    protected function monitorAllDevices()
    {
        $devices = Device::where('status', 'active')->get();
        $this->info("Monitoring {$devices->count()} devices...");

        $bar = $this->output->createProgressBar($devices->count());
        $bar->start();

        foreach ($devices as $device) {
            $metrics = $this->networkHealthService->monitorDevice($device);
            
            if (!empty($metrics)) {
                Log::info("Monitored device {$device->hostname}", $metrics);
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
    }

    protected function displayMetrics(Device $device, array $metrics)
    {
        $this->table(
            ['Metric', 'Value'],
            [
                ['Latency', $metrics['latency'] . ' ms'],
                ['Packet Loss', $metrics['packet_loss'] . '%'],
                ['Status', $metrics['interface_status']['status'] ?? 'unknown'],
                ['Signal Strength', $metrics['signal_quality']['signal_strength'] ?? 'N/A'],
            ]
        );

        if (!empty($metrics['alerts'])) {
            $this->error('Alerts:');
            foreach ($metrics['alerts'] as $alert) {
                $this->line(" - {$alert['message']} ({$alert['severity']})");
            }
        }
    }

    protected function showSummary()
    {
        $summary = $this->networkHealthService->getNetworkHealthSummary();

        $this->newLine();
        $this->info('Network Health Summary:');
        $this->table(
            ['Metric', 'Value'],
            [
                ['Total Devices', $summary['total_devices']],
                ['Devices with Issues', $summary['devices_with_issues']],
                ['Average Latency', round($summary['average_latency'], 2) . ' ms'],
                ['Average Packet Loss', round($summary['average_packet_loss'], 2) . '%'],
            ]
        );

        if (!empty($summary['alerts'])) {
            $this->error('Active Alerts:');
            foreach ($summary['alerts'] as $type => $alerts) {
                $this->line(" - " . ucfirst(str_replace('_', ' ', $type)) . ': ' . count($alerts));
            }
        }
    }
}
