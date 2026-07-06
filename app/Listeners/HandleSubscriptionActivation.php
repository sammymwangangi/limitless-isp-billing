<?php

namespace App\Listeners;

use App\Events\SubscriptionActivated;
use App\Services\SmsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class HandleSubscriptionActivation implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * Provisioning (RADIUS writes + welcome SMS) runs off the M-Pesa callback
     * request so Safaricom gets a fast response. The tenant context is restored
     * on the worker by Tenancy's QueueTenancyBootstrapper.
     */
    public $tries = 3;

    public $backoff = 30;

    protected $smsService;

    public function __construct(SmsService $smsService)
    {
        $this->smsService = $smsService;
    }
    public function handle(SubscriptionActivated $event)
    {
        $subscription = $event->subscription;
        $customer = $subscription->customer;
        $package = $subscription->package;

        try {
            // A renewal often reactivates a customer who was suspended when their
            // previous cycle lapsed. Bring the customer record back to active so
            // it agrees with the now-active subscription.
            if (! $customer->is_active) {
                $customer->update(['is_active' => true]);
            }

            // Update RADIUS database. Key on username + attribute: radcheck holds
            // several rows per user, so matching on username alone can overwrite
            // the wrong attribute row.
            DB::connection('radius')->table('radcheck')->updateOrInsert(
                [
                    'username' => $customer->radius_username,
                    'attribute' => 'Cleartext-Password',
                ],
                [
                    'op' => ':=',
                    'value' => $customer->radius_password
                ]
            );

            // Lift any suspension block left by checkAndSuspendOverdueAccounts,
            // otherwise a paid-up renewal would still be rejected at PPPoE login.
            DB::connection('radius')->table('radcheck')
                ->where('username', $customer->radius_username)
                ->where('attribute', 'Auth-Type')
                ->where('value', 'Reject')
                ->delete();

            DB::connection('radius')->table('radreply')->updateOrInsert(
                [
                    'username' => $customer->radius_username,
                    'attribute' => 'WISPr-Bandwidth-Max-Up'
                ],
                [
                    'op' => ':=',
                    'value' => $package->upload_speed
                ]
            );

            DB::connection('radius')->table('radreply')->updateOrInsert(
                [
                    'username' => $customer->radius_username,
                    'attribute' => 'WISPr-Bandwidth-Max-Down'
                ],
                [
                    'op' => ':=',
                    'value' => $package->download_speed
                ]
            );

            // Update payment and invoice status
            $payment = $subscription->payments()->latest()->first();
            if ($payment) {
                $payment->update(['status' => 'completed']);
                
                // Update invoice
                $invoice = \App\Models\Invoice::where('subscription_id', $subscription->id)
                    ->latest()
                    ->first();
                if ($invoice) {
                    $invoice->update([
                        'status' => 'paid',
                        'paid_at' => now(),
                    ]);
                }

                // Update transaction
                $transaction = \App\Models\Transaction::where('subscription_id', $subscription->id)
                    ->where('type', 'payment')
                    ->latest()
                    ->first();
                if ($transaction) {
                    $transaction->update(['status' => 'completed']);
                }
            }

            // Create usage transaction
            \App\Models\Transaction::create([
                'customer_id' => $customer->id,
                'subscription_id' => $subscription->id,
                'type' => 'subscription',
                'amount' => $subscription->package->price,
                'status' => 'completed',
                'metadata' => [
                    'package_name' => $package->name,
                    'validity_days' => $package->validity_days,
                    'start_date' => $subscription->start_date,
                    'end_date' => $subscription->end_date,
                ],
            ]);

            // Send welcome SMS
            $this->smsService->send(
                $customer->phone,
                "Welcome to our ISP! Your {$package->name} package is now active. Your credentials:\nUsername: {$customer->username}\nPassword: {$customer->password}"
            );

            Log::info('Subscription activated successfully', [
                'subscription_id' => $subscription->id,
                'customer_id' => $customer->id,
                'package_id' => $package->id,
                'username' => $customer->username
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to handle subscription activation', [
                'subscription_id' => $subscription->id,
                'error' => $e->getMessage()
            ]);

            throw $e;
        }
    }
}
