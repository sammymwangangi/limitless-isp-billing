<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SyncRadiusCredentials extends Command
{
    protected $signature = 'radius:sync-credentials';
    protected $description = 'Sync RADIUS credentials for active subscriptions';

    public function handle()
    {
        \App\Services\Radius\RadiusIdentity::tenantId();
        $this->info('Syncing RADIUS credentials...');
        
        $activeSubscriptions = Subscription::where('status', 'active')
            ->with(['customer', 'package'])
            ->get();

        foreach ($activeSubscriptions as $subscription) {
            $customer = $subscription->customer;
            $package = $subscription->package;
            
            $this->info("Processing subscription {$subscription->id} for customer: {$customer->name}");
            
            try {
                // Update RADIUS database
                DB::connection('radius')->table('radcheck')->updateOrInsert(
                    ['username' => \App\Services\Radius\RadiusIdentity::username($customer->radius_username), 'attribute' => 'Cleartext-Password'],
                    [
                        'attribute' => 'Cleartext-Password',
                        'op' => ':=',
                        'value' => $customer->radius_password
                    ]
                );

                DB::connection('radius')->table('radreply')->updateOrInsert(
                    [
                        'username' => \App\Services\Radius\RadiusIdentity::username($customer->radius_username),
                        'attribute' => 'WISPr-Bandwidth-Max-Up'
                    ],
                    [
                        'op' => ':=',
                        'value' => $package->upload_speed * 1_000_000 // WISPr uses bits per second
                    ]
                );

                DB::connection('radius')->table('radreply')->updateOrInsert(
                    [
                        'username' => \App\Services\Radius\RadiusIdentity::username($customer->radius_username),
                        'attribute' => 'WISPr-Bandwidth-Max-Down'
                    ],
                    [
                        'op' => ':=',
                        'value' => $package->download_speed * 1_000_000 // WISPr uses bits per second
                    ]
                );

                $this->info("Successfully synced RADIUS credentials for {$customer->name}");
            } catch (\Exception $e) {
                $this->error("Failed to sync RADIUS credentials for {$customer->name}: " . $e->getMessage());
                Log::error("Failed to sync RADIUS credentials", [
                    'customer' => $customer->id,
                    'error' => $e->getMessage()
                ]);
            }
        }

        $this->info('Done!');
    }
}
