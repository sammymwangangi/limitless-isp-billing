<?php

namespace App\Services\Billing;

use App\Models\Plan;
use App\Models\Tenant;
use App\Models\TenantInvoice;
use Illuminate\Support\Carbon;

/**
 * Platform-side billing: charges each ISP (tenant) a one-off setup fee plus a
 * recurring monthly subscription for their plan, and suspends tenants that fall
 * far enough behind.
 *
 * Payment SOURCE is deliberately decoupled — {@see markInvoicePaid()} is the
 * single settlement point, called today by manual reconciliation in the platform
 * admin and (later) by an automated platform M-Pesa callback.
 */
class TenantBillingService
{
    /**
     * Run a full billing pass: raise any missing setup/subscription invoices,
     * flag overdue ones, and suspend tenants past the grace period.
     *
     * @return array{invoiced: int, overdue: int, suspended: int}
     */
    public function runBilling(): array
    {
        $invoiced = 0;

        foreach (Tenant::all() as $tenant) {
            $plan = $this->paidPlanFor($tenant);
            if (! $plan) {
                continue; // trial / free / negotiated — nothing to auto-bill
            }

            $invoiced += $this->ensureSetupInvoice($tenant, $plan);
            $invoiced += $this->ensureCurrentSubscriptionInvoice($tenant, $plan);
        }

        $overdue = $this->flagOverdue();
        $suspended = $this->suspendOverdueTenants();

        return compact('invoiced', 'overdue', 'suspended');
    }

    /**
     * The tenant's plan, but only when it is a real paid plan we can bill.
     * Trial tenants (plan = 'trial') and unpriced plans return null.
     */
    protected function paidPlanFor(Tenant $tenant): ?Plan
    {
        if (! $tenant->plan || $tenant->plan === 'trial') {
            return null;
        }

        $plan = Plan::where('slug', $tenant->plan)->first();

        if (! $plan || (float) $plan->price_monthly <= 0) {
            return null;
        }

        return $plan;
    }

    /** Raise the one-off setup fee the first time a tenant is on a paid plan. */
    protected function ensureSetupInvoice(Tenant $tenant, Plan $plan): int
    {
        if ((float) $plan->setup_fee <= 0) {
            return 0;
        }

        $exists = TenantInvoice::where('tenant_id', $tenant->id)
            ->where('type', 'setup')
            ->exists();

        if ($exists) {
            return 0;
        }

        TenantInvoice::create([
            'tenant_id'   => $tenant->id,
            'plan_slug'   => $plan->slug,
            'type'        => 'setup',
            'description' => "One-off setup fee — {$plan->name}",
            'amount'      => $plan->setup_fee,
            'due_date'    => today(),
            'status'      => 'pending',
        ]);

        return 1;
    }

    /** Raise this month's subscription charge if it hasn't been billed yet. */
    protected function ensureCurrentSubscriptionInvoice(Tenant $tenant, Plan $plan): int
    {
        $periodStart = Carbon::now()->startOfMonth();
        $periodEnd = Carbon::now()->endOfMonth();

        $exists = TenantInvoice::where('tenant_id', $tenant->id)
            ->where('type', 'subscription')
            ->whereDate('period_start', $periodStart->toDateString())
            ->exists();

        if ($exists) {
            return 0;
        }

        TenantInvoice::create([
            'tenant_id'    => $tenant->id,
            'plan_slug'    => $plan->slug,
            'type'         => 'subscription',
            'description'  => "{$plan->name} — " . $periodStart->format('M Y'),
            'amount'       => $plan->price_monthly,
            'period_start' => $periodStart->toDateString(),
            'period_end'   => $periodEnd->toDateString(),
            'due_date'     => $periodStart->toDateString(),
            'status'       => 'pending',
        ]);

        return 1;
    }

    /** Move past-due pending invoices to the `overdue` state. */
    protected function flagOverdue(): int
    {
        return TenantInvoice::where('status', 'pending')
            ->whereDate('due_date', '<', today())
            ->update(['status' => 'overdue']);
    }

    /**
     * Suspend any active tenant with an invoice overdue by more than the grace
     * period. Enforcement of the suspension is handled by EnsureTenantIsActive.
     */
    public function suspendOverdueTenants(): int
    {
        $graceDays = (int) config('platform_billing.grace_days', 7);
        $cutoff = today()->subDays($graceDays);
        $suspended = 0;

        $tenantIds = TenantInvoice::whereIn('status', ['pending', 'overdue'])
            ->whereDate('due_date', '<', $cutoff->toDateString())
            ->pluck('tenant_id')
            ->unique();

        foreach ($tenantIds as $tenantId) {
            $tenant = Tenant::find($tenantId);

            if ($tenant && $tenant->is_active) {
                $tenant->update(['is_active' => false]);
                $suspended++;
            }
        }

        return $suspended;
    }

    /**
     * Settle a tenant invoice. THE single settlement entry point (manual now,
     * automated M-Pesa later). Reactivates a tenant that was suspended for
     * non-payment once they have nothing else outstanding.
     */
    public function markInvoicePaid(TenantInvoice $invoice, string $method = 'manual', ?string $reference = null): TenantInvoice
    {
        if ($invoice->status === 'paid') {
            return $invoice;
        }

        $invoice->update([
            'status'            => 'paid',
            'paid_at'           => now(),
            'payment_method'    => $method,
            'payment_reference' => $reference,
        ]);

        $tenant = Tenant::find($invoice->tenant_id);

        if ($tenant && ! $tenant->is_active && ! $this->hasOutstanding($tenant)) {
            $tenant->update(['is_active' => true]);
        }

        return $invoice;
    }

    /** Does the tenant still have any unpaid (pending/overdue) invoice? */
    public function hasOutstanding(Tenant $tenant): bool
    {
        return TenantInvoice::where('tenant_id', $tenant->id)
            ->whereIn('status', ['pending', 'overdue'])
            ->exists();
    }
}
