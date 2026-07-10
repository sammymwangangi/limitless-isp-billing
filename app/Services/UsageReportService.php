<?php

namespace App\Services;

use App\Models\Subscription;
use Illuminate\Support\Collection;

/**
 * Admin-side data-usage reporting, aggregated from Subscription.data_used_mb
 * (kept current by RadiusService::updateCustomerUsage).
 */
class UsageReportService
{
    /**
     * @return array{total_mb: int, active_subscribers: int, avg_mb: float}
     */
    public function totals(): array
    {
        $totalMb = (int) Subscription::sum('data_used_mb');
        $active = Subscription::where('status', 'active')->count();

        return [
            'total_mb'           => $totalMb,
            'active_subscribers' => $active,
            'avg_mb'             => $active > 0 ? round($totalMb / $active, 1) : 0.0,
        ];
    }

    /**
     * Highest-consuming subscriptions this cycle.
     *
     * @return Collection<int, Subscription>
     */
    public function topConsumers(int $limit = 10): Collection
    {
        return Subscription::with(['customer', 'package'])
            ->where('data_used_mb', '>', 0)
            ->orderByDesc('data_used_mb')
            ->limit($limit)
            ->get();
    }

    /**
     * Total usage grouped by package.
     *
     * @return Collection<int, object{package_id: int, total_mb: int, subscribers: int}>
     */
    public function usageByPackage(): Collection
    {
        return Subscription::query()
            ->selectRaw('package_id, SUM(data_used_mb) as total_mb, COUNT(*) as subscribers')
            ->groupBy('package_id')
            ->with('package')
            ->get();
    }
}
