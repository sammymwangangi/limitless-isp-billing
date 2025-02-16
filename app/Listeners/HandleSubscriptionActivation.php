<?php

namespace App\Listeners;

use App\Events\SubscriptionActivated;
use App\Services\SmsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class HandleSubscriptionActivation
{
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
            // Update RADIUS database
            DB::connection('radius')->table('radcheck')->updateOrInsert(
                ['username' => $customer->radius_username],
                [
                    'attribute' => 'Cleartext-Password',
                    'op' => ':=',
                    'value' => $customer->radius_password
                ]
            );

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
