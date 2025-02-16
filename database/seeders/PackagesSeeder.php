<?php

namespace Database\Seeders;

use App\Models\Package;
use Illuminate\Database\Seeder;

class PackagesSeeder extends Seeder
{
    public function run(): void
    {
        $packages = [
            [
                'name' => 'Basic Home',
                'description' => 'Perfect for basic browsing and email',
                'price' => 2999.99,
                'download_speed' => 10,
                'upload_speed' => 5,
                'data_cap' => null, // Unlimited
                'throttle_speed' => 2,
                'burst_enabled' => false,
                'priority' => 3,
                'validity_days' => 30,
                'billing_cycle' => 'monthly',
                'features' => json_encode([
                    'Basic Support',
                    'Email & Web Browsing',
                    'Unlimited Data',
                ]),
                'is_active' => true,
            ],
            [
                'name' => 'Pro Gamer',
                'description' => 'Optimized for online gaming with low latency',
                'price' => 5999.99,
                'download_speed' => 50,
                'upload_speed' => 25,
                'data_cap' => null, // Unlimited
                'throttle_speed' => 10,
                'burst_enabled' => true,
                'priority' => 1,
                'validity_days' => 30,
                'billing_cycle' => 'monthly',
                'features' => json_encode([
                    'Priority Support',
                    'Low Latency Gaming',
                    'Unlimited Data',
                    'QoS for Gaming',
                ]),
                'is_active' => true,
            ],
            [
                'name' => 'Business Pro',
                'description' => 'Reliable high-speed internet for businesses',
                'price' => 9999.99,
                'download_speed' => 100,
                'upload_speed' => 50,
                'data_cap' => null, // Unlimited
                'throttle_speed' => 20,
                'burst_enabled' => true,
                'priority' => 1,
                'validity_days' => 30,
                'billing_cycle' => 'monthly',
                'features' => json_encode([
                    '24/7 Premium Support',
                    'Static IP',
                    'Unlimited Data',
                    'Business SLA',
                    'Priority Network',
                ]),
                'is_active' => true,
            ],
            [
                'name' => 'Student Plan',
                'description' => 'Affordable plan for students',
                'price' => 1499.99,
                'download_speed' => 15,
                'upload_speed' => 5,
                'data_cap' => 100 * 1024, // 100 GB in MB
                'throttle_speed' => 1,
                'burst_enabled' => false,
                'priority' => 3,
                'validity_days' => 30,
                'billing_cycle' => 'monthly',
                'features' => json_encode([
                    'Basic Support',
                    'Student ID Required',
                    '100GB Data Cap',
                ]),
                'is_active' => true,
            ],
            [
                'name' => 'Weekend Special',
                'description' => 'High-speed weekend package',
                'price' => 999.99,
                'download_speed' => 30,
                'upload_speed' => 15,
                'data_cap' => 50 * 1024, // 50 GB in MB
                'throttle_speed' => 2,
                'burst_enabled' => true,
                'priority' => 2,
                'validity_days' => 2,
                'billing_cycle' => 'once',
                'features' => json_encode([
                    'Weekend Only',
                    'Basic Support',
                    '50GB Data Cap',
                    'Burst Speed Support',
                ]),
                'is_active' => true,
            ],
        ];

        foreach ($packages as $package) {
            Package::create($package);
        }
    }
}
