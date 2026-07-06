<?php

namespace App\Services\Billing;

use App\Exceptions\DarajaNotConfiguredException;
use App\Models\Subscription;
use App\Services\PaymentService;
use App\Services\SmsService;
use Illuminate\Support\Facades\Log;

/**
 * Drives the monthly renewal lifecycle for the CURRENTLY-INITIALIZED tenant.
 *
 * It never initializes tenancy itself — the caller (the scheduled command) is
 * responsible for entering each tenant's context before invoking process(),
 * because both the payment gateway and the SMS gateway are tenant-scoped.
 */
class SubscriptionRenewalService
{
    public function __construct(
        protected SmsService $sms,
    ) {
    }

    /**
     * @return array{reminders: int, renewals: int}
     */
    public function process(): array
    {
        return [
            'reminders' => $this->sendReminders(),
            'renewals'  => $this->processRenewals(),
        ];
    }

    /**
     * Warn still-active subscribers whose billing date falls inside the reminder
     * window. Sent at most once per cycle (keyed off next_billing_date).
     */
    protected function sendReminders(): int
    {
        $days = (int) config('billing.reminder_days_before', 3);

        $due = Subscription::query()
            ->where('status', 'active')
            ->whereNotNull('next_billing_date')
            ->whereBetween('next_billing_date', [now(), now()->addDays($days)])
            ->with(['customer', 'package'])
            ->get();

        $sent = 0;

        foreach ($due as $subscription) {
            if ($this->reminderAlreadySent($subscription)) {
                continue;
            }

            $customer = $subscription->customer;
            $package  = $subscription->package;

            if (! $customer || ! $customer->phone || ! $package) {
                continue;
            }

            $currency = config('billing.currency', 'KES');
            $amount   = number_format((float) $subscription->price, 2);
            $date     = $subscription->next_billing_date->format('d M Y');

            try {
                $this->sms->send(
                    $customer->phone,
                    "Hi {$customer->name}, your {$package->name} plan ({$currency} {$amount}) is due on {$date}. "
                    . 'Log in to pay and keep your connection active.'
                );

                $this->markReminderSent($subscription);
                $sent++;
            } catch (\Throwable $e) {
                Log::warning('Renewal reminder failed', [
                    'subscription' => $subscription->id,
                    'error'        => $e->getMessage(),
                ]);
            }
        }

        return $sent;
    }

    /**
     * Transition subscriptions whose billing date has passed. Opted-in customers
     * are charged automatically; everyone else is flipped to pending_payment so
     * the existing "Pay with M-Pesa" button reappears in the portal.
     */
    protected function processRenewals(): int
    {
        $due = Subscription::query()
            ->whereIn('status', ['active', 'suspended', 'expired'])
            ->whereNotNull('next_billing_date')
            ->where('next_billing_date', '<=', now())
            ->with(['customer', 'package'])
            ->get();

        $processed = 0;

        foreach ($due as $subscription) {
            $autoPay = config('billing.auto_pay_enabled', true) && $subscription->auto_renew;

            if ($autoPay && $this->attemptAutoPay($subscription)) {
                $processed++;
                continue;
            }

            // Manual path (also the fallback when an auto-charge cannot be started).
            $this->flipToPendingPayment($subscription);
            $processed++;
        }

        return $processed;
    }

    /**
     * Fire an STK push for an auto-renew subscription. The tenant's own Daraja
     * account is used; the STK callback ultimately reactivates the subscription
     * and advances next_billing_date. Returns false so the caller can fall back
     * to the manual path when a charge cannot be initiated.
     */
    protected function attemptAutoPay(Subscription $subscription): bool
    {
        try {
            $result = app(PaymentService::class)->initiateMpesaPayment($subscription);

            if (! empty($result['success'])) {
                // A charge is in flight — park the subscription so it is not
                // re-processed tomorrow. The callback settles it from here.
                $subscription->update(['status' => 'pending_payment']);

                Log::info('Auto-renew STK push initiated', ['subscription' => $subscription->id]);

                return true;
            }

            Log::warning('Auto-renew STK push failed', [
                'subscription' => $subscription->id,
                'message'      => $result['message'] ?? null,
            ]);

            return false;
        } catch (DarajaNotConfiguredException) {
            Log::warning('Auto-renew skipped: Daraja not configured for tenant', [
                'subscription' => $subscription->id,
            ]);

            return false;
        } catch (\Throwable $e) {
            Log::error('Auto-renew errored', [
                'subscription' => $subscription->id,
                'error'        => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Put the subscription into pending_payment and notify the customer that
     * their plan is due. Idempotent — a subscription already awaiting payment
     * is left untouched (no duplicate notice).
     */
    protected function flipToPendingPayment(Subscription $subscription): void
    {
        if ($subscription->status === 'pending_payment') {
            return;
        }

        $subscription->update(['status' => 'pending_payment']);

        $customer = $subscription->customer;
        $package  = $subscription->package;

        if (! $customer || ! $customer->phone || ! $package) {
            return;
        }

        $currency = config('billing.currency', 'KES');
        $amount   = number_format((float) $subscription->price, 2);

        try {
            $this->sms->send(
                $customer->phone,
                "Hi {$customer->name}, your {$package->name} plan is due for renewal. "
                . "Pay {$currency} {$amount} in the portal to keep your connection active."
            );
        } catch (\Throwable $e) {
            Log::warning('Renewal notice SMS failed', [
                'subscription' => $subscription->id,
                'error'        => $e->getMessage(),
            ]);
        }
    }

    protected function reminderAlreadySent(Subscription $subscription): bool
    {
        $marker = data_get($subscription->custom_attributes, 'renewal_reminder_for');

        return $marker === $subscription->next_billing_date?->toDateString();
    }

    protected function markReminderSent(Subscription $subscription): void
    {
        $attributes = $subscription->custom_attributes ?? [];
        $attributes['renewal_reminder_for'] = $subscription->next_billing_date->toDateString();

        $subscription->update(['custom_attributes' => $attributes]);
    }
}
