<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Services\RadiusService;
use Illuminate\Console\Command;

class ManageRadiusSessions extends Command
{
    protected $signature = 'radius:manage-sessions
                          {action : Action to perform (list|terminate)}
                          {--device-id= : Device ID to manage sessions for}
                          {--session-id= : Specific session ID to terminate}';

    protected $description = 'Manage RADIUS sessions for devices';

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
        $sessionId = $this->option('session-id');

        if ($action === 'list') {
            $this->listSessions($deviceId);
        } elseif ($action === 'terminate') {
            $this->terminateSessions($deviceId, $sessionId);
        } else {
            $this->error("Invalid action. Use 'list' or 'terminate'");
            return 1;
        }

        return 0;
    }

    protected function listSessions(?string $deviceId)
    {
        $devices = $deviceId 
            ? Device::where('id', $deviceId)->get()
            : Device::where('status', 'active')->get();

        $headers = ['Session ID', 'Device', 'Start Time', 'IP Address', 'NAS IP', 'Port'];
        $rows = [];

        foreach ($devices as $device) {
            $sessions = $this->radiusService->getActiveSessions($device);
            
            foreach ($sessions as $session) {
                $rows[] = [
                    $session->radacctid,
                    $device->hostname,
                    $session->acctstarttime,
                    $session->framedipaddress,
                    $session->nasipaddress,
                    $session->nasportid,
                ];
            }
        }

        if (empty($rows)) {
            $this->info('No active sessions found.');
            return;
        }

        $this->table($headers, $rows);
    }

    protected function terminateSessions(?string $deviceId, ?string $sessionId)
    {
        if ($sessionId) {
            if ($this->radiusService->terminateSession((int)$sessionId)) {
                $this->info("Successfully terminated session {$sessionId}");
            } else {
                $this->error("Failed to terminate session {$sessionId}");
            }
            return;
        }

        if (!$deviceId) {
            $this->error('Either --device-id or --session-id must be provided for terminate action');
            return;
        }

        $device = Device::find($deviceId);
        if (!$device) {
            $this->error("Device not found: {$deviceId}");
            return;
        }

        $sessions = $this->radiusService->getActiveSessions($device);
        $terminated = 0;

        foreach ($sessions as $session) {
            if ($this->radiusService->terminateSession($session->radacctid)) {
                $terminated++;
            }
        }

        $this->info("Terminated {$terminated} sessions for device {$device->hostname}");
    }
}
