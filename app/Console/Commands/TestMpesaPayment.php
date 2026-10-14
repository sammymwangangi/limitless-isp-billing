<?php

namespace App\Console\Commands;

use App\Models\Package;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Customer;
use App\Services\PaymentService;
use Illuminate\Console\Command;

class TestMpesaPayment extends Command
{
    protected $signature = 'mpesa:test-payment {tenant} {phone=254708374149}';
    protected $description = 'Test M-Pesa payment integration using a tenant\'s sandbox credentials';

    public function handle()
    {
        $this->info('Testing M-Pesa Payment Integration...');

        // Resolve and initialize the tenant whose Daraja account we are testing.
        $tenant = Tenant::find($this->argument('tenant'));

        if (! $tenant) {
            $this->error("❌ Tenant [{$this->argument('tenant')}] not found!");
            return 1;
        }

        tenancy()->initialize($tenant);
        $this->info("Initialized tenant: {$tenant->id}");

        // Verify the tenant has its own Daraja credentials configured.
        $this->info('Verifying tenant M-Pesa configuration...');
        $creds = $tenant->getDarajaCredentials();

        if (empty($creds['shortcode']) || empty($creds['passkey'])) {
            $this->error('❌ Tenant is missing Daraja shortcode or passkey!');
            tenancy()->end();
            return 1;
        }

        // Create test package with unique name
        $this->info('Creating test package...');
        $timestamp = now()->format('YmdHis');
        $package = new Package([
            'name' => "Test Package {$timestamp}",
            'description' => 'Test package for M-Pesa integration',
            'price' => 100, // 100 KES for testing (M-Pesa sandbox requires integer amounts)
            'download_speed' => 10,
            'upload_speed' => 5,
            'data_cap_mb' => 1024, // 1GB
            'throttle_speed' => 1,
            'burst_enabled' => false,
            'priority' => 1,
            'billing_cycle' => 'monthly',
            'features' => json_encode(['Basic Internet']),
            'validity_days' => 30,
            'is_active' => true
        ]);
        $package->save();
        $this->info('Package created with ID: ' . $package->id);

        // Create test user with unique email
        $this->info('Creating test user...');
        $user = new User([
            'name' => "Test User {$timestamp}",
            'email' => "test{$timestamp}@example.com",
            'phone' => $this->argument('phone'),
            'password' => bcrypt('password'),
            'type' => 'customer',
        ]);
        $user->save();
        $this->info('User created with ID: ' . $user->id);

        // Create customer record
        $this->info('Creating customer record...');
        $customer = Customer::create([
            'user_id' => $user->id,
            'name' => "Test Customer {$timestamp}",
            'email' => "test{$timestamp}@example.com",
            'phone' => $this->argument('phone'),
            'address' => 'Test Address',
            'city' => 'Test City',
            'radius_username' => "user{$timestamp}",
            'radius_password' => "pass{$timestamp}",
        ]);
        $this->info('Customer created with ID: ' . $customer->id);

        // Create test subscription
        $this->info('Creating test subscription...');
        $subscription = Subscription::create([
            'customer_id' => $customer->id,
            'package_id' => $package->id,
            'status' => 'pending',
            'start_date' => now(),
            'end_date' => now()->addDays($package->validity_days),
            'next_billing_date' => now()->addDays($package->validity_days),
            'price' => $package->price,
        ]);

        $this->info("\nTest Data:");
        $this->info("Package: {$package->name} (KES {$package->price})");
        $this->info("User: {$user->name} ({$user->phone})");
        $this->info("Subscription ID: {$subscription->id}");

        // Initiate payment
        $this->info("\nInitiating STK Push...");
        $paymentService = app(PaymentService::class);
        $result = $paymentService->initiateMpesaPayment($subscription);

        if ($result['success']) {
            $this->info('✅ STK Push initiated successfully!');
            $this->info('CheckoutRequestID: ' . ($result['data']['CheckoutRequestID'] ?? 'N/A'));
            $this->info("\nInstructions:");
            $this->info("1. Check your phone ({$user->phone}) for the STK push");
            $this->info("2. Enter PIN: 0000 (sandbox test PIN)");
            $this->info("3. Wait for callback (may take a few seconds in sandbox)");
            
            // Monitor payment status
            $this->info("\nMonitoring payment status...");
            $payment = $subscription->payments()->latest()->first();
            
            if ($payment) {
                $maxAttempts = 10;
                $attempt = 0;
                
                while ($attempt < $maxAttempts) {
                    $status = $paymentService->checkPaymentStatus($payment);
                    $this->info("Status check attempt " . ($attempt + 1) . ": " . ($status['status'] ?? 'pending'));
                    
                    if (isset($status['status']) && $status['status'] === 'completed') {
                        $this->info('✅ Payment completed successfully!');
                        return 0;
                    }
                    
                    $attempt++;
                    sleep(3); // Wait 3 seconds between checks
                }
                
                $this->warn("Payment status check timed out. Check callback manually.");
            }
        } else {
            $this->error('❌ Failed to initiate payment: ' . ($result['message'] ?? 'Unknown error'));
            return 1;
        }

        return 0;
    }
}
