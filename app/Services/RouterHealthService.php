<?php

namespace App\Services;

use App\Models\Router;
use Illuminate\Support\Collection;

/**
 * Router-level health: a rollup of each router's device fleet plus a reachability
 * probe against its API port. Complements the device-level NetworkHealthService.
 */
class RouterHealthService
{
    /**
     * Per-router health summary, derived purely from stored data (deterministic).
     *
     * @return Collection<int, array{router: Router, total_devices: int, online_devices: int, health: string}>
     */
    public function summary(): Collection
    {
        return Router::query()
            ->withCount([
                'devices',
                'devices as online_devices_count' => fn ($q) => $q->where('status', 'active'),
            ])
            ->get()
            ->map(fn (Router $router) => [
                'router'         => $router,
                'total_devices'  => $router->devices_count,
                'online_devices' => $router->online_devices_count,
                'health'         => $this->deriveHealth($router, $router->devices_count, $router->online_devices_count),
            ]);
    }

    /** Classify a router's health from its status and the share of active devices. */
    public function deriveHealth(Router $router, int $total, int $online): string
    {
        if ($router->status === 'offline') {
            return 'down';
        }

        if ($router->status === 'maintenance') {
            return 'maintenance';
        }

        if ($total === 0) {
            return 'idle';
        }

        $ratio = $online / $total;

        return match (true) {
            $ratio >= 0.8 => 'healthy',
            $ratio >= 0.4 => 'degraded',
            default       => 'critical',
        };
    }

    /**
     * TCP-probe every router's API port and update its status + last_checked_at.
     * Routers in maintenance are left untouched. Returns the number checked.
     */
    public function refreshStatuses(int $timeout = 2): int
    {
        $checked = 0;

        foreach (Router::all() as $router) {
            if ($router->status === 'maintenance') {
                continue;
            }

            $router->update([
                'status'          => $this->probe($router, $timeout) ? 'active' : 'offline',
                'last_checked_at' => now(),
            ]);

            $checked++;
        }

        return $checked;
    }

    /** Is the router's API port reachable? */
    public function probe(Router $router, int $timeout = 2): bool
    {
        if (empty($router->ip_address)) {
            return false;
        }

        $port = (int) ($router->api_port ?: 8728);
        $handle = @fsockopen($router->ip_address, $port, $errno, $errstr, $timeout);

        if ($handle) {
            fclose($handle);

            return true;
        }

        return false;
    }
}
