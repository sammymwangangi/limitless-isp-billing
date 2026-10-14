<?php

namespace App\Services\Dashboard;

use App\Models\Device;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Builder;

/**
 * Revenue-first dashboard metrics and action queues for the active tenant.
 * All queries run against the tenant database (call within tenant context).
 *
 * Action-queue definitions (documented because they encode product judgement):
 *  - overdue invoices    : not paid and past due date
 *  - renewals due        : active subscriptions ending within N hours (default 48)
 *  - expiring soon       : active subscriptions ending within N days (default 7)
 *  - at-risk subscribers : active subscriptions with no completed payment in N days (default 30)
 *  - churned             : subscriptions marked cancelled or expired
 */
class DashboardMetrics
{
    // -------------------------------------------------------------------------
    // KPIs
    // -------------------------------------------------------------------------

    public function revenueToday(): float
    {
        return (float) Payment::query()
            ->where('status', 'completed')
            ->whereDate('updated_at', today())
            ->sum('amount');
    }

    public function activeSubscriptions(): int
    {
        return Subscription::query()->where('status', 'active')->count();
    }

    public function onlineNow(): int
    {
        return Device::query()
            ->where('last_seen', '>=', now()->subMinutes(5))
            ->count();
    }

    // -------------------------------------------------------------------------
    // Action queues (return builders so widgets can both count and list)
    // -------------------------------------------------------------------------

    public function overdueInvoices(): Builder
    {
        return Invoice::query()
            ->where('status', '!=', 'paid')
            ->whereNotNull('due_date')
            ->where('due_date', '<', now());
    }

    public function renewalsDue(int $hours = 48): Builder
    {
        return Subscription::query()
            ->where('status', 'active')
            ->whereNotNull('end_date')
            ->whereBetween('end_date', [now(), now()->addHours($hours)]);
    }

    public function expiringSoon(int $days = 7): Builder
    {
        return Subscription::query()
            ->where('status', 'active')
            ->whereNotNull('end_date')
            ->whereBetween('end_date', [now(), now()->addDays($days)]);
    }

    public function atRiskSubscribers(int $idleDays = 30): Builder
    {
        $cutoff = now()->subDays($idleDays);

        return Subscription::query()
            ->where('status', 'active')
            ->whereDoesntHave('payments', function ($query) use ($cutoff) {
                $query->where('status', 'completed')->where('updated_at', '>=', $cutoff);
            });
    }

    public function churnedSubscriptions(): Builder
    {
        return Subscription::query()->whereIn('status', ['cancelled', 'expired']);
    }
}
