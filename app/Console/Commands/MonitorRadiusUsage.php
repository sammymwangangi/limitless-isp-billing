<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\RadiusService;
use Illuminate\Console\Command;

class MonitorRadiusUsage extends Command
{
    protected $signature = 'radius:monitor-usage';
    protected $description = 'Monitor RADIUS usage and suspend overdue accounts';

    public function handle(RadiusService $radiusService)
    {
        $this->info('Starting RADIUS usage monitoring...');

        // Update usage for all active customers
        $activeCustomers = Customer::whereHas('subscriptions', function ($query) {
            $query->where('status', 'active');
        })->get();

        foreach ($activeCustomers as $customer) {
            $radiusService->updateCustomerUsage($customer);
        }

        $this->info('Usage updated for ' . $activeCustomers->count() . ' customers');

        // Check and suspend overdue accounts
        $radiusService->checkAndSuspendOverdueAccounts();
        
        $this->info('Completed RADIUS usage monitoring');
    }
}
