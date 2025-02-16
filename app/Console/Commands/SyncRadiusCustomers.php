<?php

namespace App\Console\Commands;

use App\Models\Customer;
use App\Services\RadiusService;
use Illuminate\Console\Command;

class SyncRadiusCustomers extends Command
{
    protected $signature = 'radius:sync-customers {--customer-id= : Sync specific customer}';
    protected $description = 'Sync customers with RADIUS server';

    public function handle(RadiusService $radiusService)
    {
        $this->info('Starting RADIUS customer sync...');

        if ($customerId = $this->option('customer-id')) {
            $customer = Customer::find($customerId);
            if (!$customer) {
                $this->error("Customer with ID {$customerId} not found");
                return 1;
            }
            $this->syncCustomer($radiusService, $customer);
        } else {
            $customers = Customer::all();
            $bar = $this->output->createProgressBar($customers->count());
            
            foreach ($customers as $customer) {
                $this->syncCustomer($radiusService, $customer);
                $bar->advance();
            }
            
            $bar->finish();
            $this->newLine();
        }

        $this->info('RADIUS sync completed');
    }

    protected function syncCustomer(RadiusService $radiusService, Customer $customer)
    {
        try {
            $radiusService->syncCustomerCredentials($customer);
            $radiusService->updateCustomerUsage($customer);
        } catch (\Exception $e) {
            $this->error("Failed to sync customer {$customer->id}: " . $e->getMessage());
        }
    }
}
