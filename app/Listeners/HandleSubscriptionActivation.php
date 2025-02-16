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
                    'value' => $package->upload_speed_kbps
                ]
            );

            DB::connection('radius')->table('radreply')->updateOrInsert(
                [
                    'username' => $customer->radius_username,
                    'attribute' => 'WISPr-Bandwidth-Max-Down'
                ],
                [
                    'op' => ':=',
                    'value' => $package->download_speed_kbps
                ]
            );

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
