<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Customer;

class FixCustomerRadiusCredentials extends Command
{
    protected $signature = 'customers:fix-radius-credentials';
    protected $description = 'Fix missing RADIUS credentials for existing customers';

    public function handle()
    {
        $this->info('Fixing RADIUS credentials for customers...');
        
        $customers = Customer::whereNull('radius_username')
            ->orWhereNull('radius_password')
            ->get();

        foreach ($customers as $customer) {
            $this->info("Processing customer: {$customer->name}");
            
            // The boot method will automatically set the credentials
            $customer->save();
            
            $this->info("Updated: username={$customer->radius_username}");
        }

        $this->info('Done!');
    }
}
