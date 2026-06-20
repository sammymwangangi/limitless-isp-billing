<?php

namespace Database\Seeders;

use App\Models\Router;
use App\Models\IpPool;
use App\Models\IpAddress;
use App\Models\Device;
use App\Models\Customer;
use Illuminate\Database\Seeder;

class NetworkingSeeder extends Seeder
{
    public function run(): void
    {
        // Create Distribution Routers
        $router1 = Router::create([
            'name' => 'Core-Router-01',
            'ip_address' => '10.0.0.1',
            'nas_identifier' => 'MKT-CORE-01',
            'type' => 'pppoe',
            'api_port' => 8728,
            'api_username' => 'admin',
            'api_password' => 'admin123',
            'description' => 'Main Distribution Router',
            'location' => 'HQ Data Center',
            'status' => 'active',
        ]);

        $router2 = Router::create([
            'name' => 'Edge-Router-01',
            'ip_address' => '10.0.0.2',
            'nas_identifier' => 'MKT-EDGE-01',
            'type' => 'hotspot',
            'api_port' => 8728,
            'api_username' => 'admin',
            'api_password' => 'admin123',
            'description' => 'Edge Distribution Router',
            'location' => 'Branch Office',
            'status' => 'active',
        ]);

        // Create IP Pools
        $pool1 = IpPool::create([
            'router_id' => $router1->id,
            'name' => 'PPPoE-Pool-01',
            'network' => '172.16.0.0',
            'netmask' => '255.255.0.0',
            'gateway' => '172.16.0.1',
            'range_start' => '172.16.1.1',
            'range_end' => '172.16.254.254',
            'type' => 'dynamic',
            'description' => 'PPPoE Client Pool',
            'status' => 'active',
        ]);

        $pool2 = IpPool::create([
            'router_id' => $router2->id,
            'name' => 'Hotspot-Pool-01',
            'network' => '192.168.0.0',
            'netmask' => '255.255.0.0',
            'gateway' => '192.168.0.1',
            'range_start' => '192.168.1.1',
            'range_end' => '192.168.254.254',
            'type' => 'dynamic',
            'description' => 'Hotspot Client Pool',
            'status' => 'active',
        ]);

        // Get some customers to attach devices to
        $customers = Customer::take(10)->get();

        foreach ($customers as $index => $customer) {
            // Create PPPoE Device
            $device1 = Device::create([
                'customer_id' => $customer->id,
                'router_id' => $router1->id,
                'mac_address' => implode(':', array_map(fn() => strtoupper(dechex(random_int(0, 255))), range(1, 6))),
                'hostname' => "CPE-{$customer->id}",
                'type' => 'cpe',
                'model' => 'MikroTik hAP lite',
                'auth_type' => 'pppoe',
                'username' => "user{$customer->id}",
                'password' => 'password123',
                'status' => 'active',
                'last_seen' => now(),
            ]);

            // Assign IP from pool
            IpAddress::create([
                'ip_pool_id' => $pool1->id,
                'device_id' => $device1->id,
                'address' => "172.16.1." . ($index + 10),
                'type' => 'dynamic',
                'status' => 'assigned',
                'lease_start' => now(),
                'lease_end' => now()->addDays(1),
            ]);

            // Create Hotspot Device (if customer index is even)
            if ($index % 2 === 0) {
                $device2 = Device::create([
                    'customer_id' => $customer->id,
                    'router_id' => $router2->id,
                    'mac_address' => implode(':', array_map(fn() => strtoupper(dechex(random_int(0, 255))), range(1, 6))),
                    'hostname' => "MOBILE-{$customer->id}",
                    'type' => 'mobile',
                    'model' => 'Android Device',
                    'auth_type' => 'hotspot',
                    'username' => "hotspot{$customer->id}",
                    'password' => 'password123',
                    'status' => 'active',
                    'last_seen' => now(),
                ]);

                IpAddress::create([
                    'ip_pool_id' => $pool2->id,
                    'device_id' => $device2->id,
                    'address' => "192.168.1." . ($index + 10),
                    'type' => 'dynamic',
                    'status' => 'assigned',
                    'lease_start' => now(),
                    'lease_end' => now()->addHours(4),
                ]);
            }
        }
    }
}