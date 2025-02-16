<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Subscription;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use App\Notifications\DataUsageAlert;

class UsageAlertService
{
    // Alert thresholds in percentage
    protected $thresholds = [80, 90, 100];

    public function checkUsageAlerts()
    {
        $activeSubscriptions = Subscription::where('status', 'active')
            ->with(['customer', 'package'])
            ->get();

        foreach ($activeSubscriptions as $subscription) {
            $this->checkSubscriptionUsage($subscription);
        }
    }

    protected function checkSubscriptionUsage(Subscription $subscription)
    {
        if (!$subscription->package->data_cap_mb) {
            return; // Skip if no data cap
        }

        $usagePercentage = ($subscription->data_used_mb / $subscription->package->data_cap_mb) * 100;

        foreach ($this->thresholds as $threshold) {
            if ($usagePercentage >= $threshold) {
                $this->sendUsageAlert($subscription, $threshold, $usagePercentage);
            }
        }
    }

    protected function sendUsageAlert(Subscription $subscription, $threshold, $usagePercentage)
    {
        try {
            $customer = $subscription->customer;
            
            // Send notification
            Notification::send($customer->users, new DataUsageAlert([
                'customer' => $customer,
                'subscription' => $subscription,
                'threshold' => $threshold,
                'usage_percentage' => $usagePercentage,
                'data_used' => $subscription->data_used_mb,
                'data_cap' => $subscription->package->data_cap_mb
            ]));

            Log::info("Usage alert sent to customer {$customer->id} for {$threshold}% threshold");
        } catch (\Exception $e) {
            Log::error("Failed to send usage alert: " . $e->getMessage());
        }
    }
}
