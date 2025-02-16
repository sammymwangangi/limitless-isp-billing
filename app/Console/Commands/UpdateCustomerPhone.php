<?php

namespace App\Console\Commands;

use App\Models\Customer;
use Illuminate\Console\Command;

class UpdateCustomerPhone extends Command
{
    protected $signature = 'customer:update-phone {email} {phone}';
    protected $description = 'Update customer phone number for testing';

    public function handle()
    {
        $email = $this->argument('email');
        $phone = $this->argument('phone');

        $customer = Customer::where('email', $email)->first();

        if (!$customer) {
            $this->error("No customer found with email: {$email}");
            return 1;
        }

        $customer->update(['phone' => $phone]);
        $this->info("✅ Updated phone number for customer: {$customer->name}");
        $this->info("New phone number: {$phone}");

        return 0;
    }
}
