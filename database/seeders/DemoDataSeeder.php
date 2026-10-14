<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Device;
use App\Models\Invoice;
use App\Models\IpAddress;
use App\Models\IpPool;
use App\Models\MpesaC2bTransaction;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Router;
use App\Models\SMS;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantInvoice;
use App\Models\Transaction;
use App\Models\User;
use App\Services\MacBindingService;
use App\Services\Radius\RadiusProvisioner;
use App\Services\VoucherService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

/**
 * Realistic demo data for a single ISP tenant ("Demo ISP"), for sales demos and
 * manual QA. Idempotent: it wipes and recreates the `demo` tenant each run.
 *
 *   php artisan db:seed --class=DemoDataSeeder
 *
 * Logins created:
 *   Platform:   admin@example.com     / password   (/platform/login)
 *   ISP Admin:  admin@demo.test       / password   (demo.<domain>/admin)
 */
class DemoDataSeeder extends Seeder
{
    protected string $tenantId = 'demo';

    protected string $shortcode = '400200';

    public function run(): void
    {
        $this->ensurePlatformAdmin();
        $tenant = $this->recreateDemoTenant();

        tenancy()->initialize($tenant);
        $this->seedTenantData();
        tenancy()->end();

        $this->seedCentralBilling();

        $this->command?->info('Demo ISP seeded. ISP admin: admin@demo.test / password');
    }

    // -------------------------------------------------------------------------
    // Central setup
    // -------------------------------------------------------------------------

    protected function ensurePlatformAdmin(): void
    {
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);

        $admin = User::updateOrCreate(
            ['email' => 'admin@example.com'],
            ['name' => 'Platform Admin', 'password' => Hash::make('password'), 'type' => 'admin'],
        );
        $admin->assignRole($role);
    }

    protected function recreateDemoTenant(): Tenant
    {
        // Clean slate so the seeder is re-runnable.
        $prefix = config('tenancy.database.prefix', 'isp_');
        DB::statement("DROP DATABASE IF EXISTS `{$prefix}{$this->tenantId}`");
        DB::table('domains')->where('tenant_id', $this->tenantId)->delete();
        DB::table('tenants')->where('id', $this->tenantId)->delete();
        TenantInvoice::where('tenant_id', $this->tenantId)->delete();
        MpesaC2bTransaction::where('tenant_id', $this->tenantId)->delete();

        // Ensure the paid plan the demo tenant sits on, with a setup fee.
        Plan::updateOrCreate(
            ['slug' => 'growth'],
            [
                'name' => 'Growth', 'price_monthly' => 4999, 'setup_fee' => 2500,
                'price_unit' => 'flat', 'max_subscribers' => 500, 'trial_days' => 14,
                'is_active' => true,
            ],
        );

        // Creating the tenant provisions isp_demo and runs all tenant migrations.
        $tenant = Tenant::create([
            'id'            => $this->tenantId,
            'name'          => 'Demo ISP',
            'slug'          => $this->tenantId,
            'plan'          => 'growth',
            'trial_ends_at' => now()->subMonths(2), // already converted to paid
            'is_active'     => true,
            'email'         => 'admin@demo.test',
            'phone'         => '254700000200',
        ]);
        $tenant->domains()->create(['domain' => $this->tenantId]);

        // Placeholder (sandbox-shaped) credentials so the payment/SMS UI reads as
        // configured. Not real secrets — replace before any live transaction.
        $tenant->setDarajaCredentials([
            'consumer_key'    => 'demo_consumer_key',
            'consumer_secret' => 'demo_consumer_secret',
            'shortcode'       => $this->shortcode,
            'passkey'         => 'demo_passkey',
            'env'             => 'sandbox',
        ]);
        $tenant->setSmsProvider('mobilesync');
        $tenant->setMobilesyncCredentials([
            'api_key'   => 'demo_sms_key',
            'sender_id' => 'DEMOISP',
            'client_id' => 'demo_client',
        ]);

        return $tenant;
    }

    // -------------------------------------------------------------------------
    // Tenant data (runs inside the demo tenant database)
    // -------------------------------------------------------------------------

    protected function seedTenantData(): void
    {
        // ISP admin user
        $role = Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
        $admin = User::create([
            'name' => 'Demo ISP Admin', 'email' => 'admin@demo.test',
            'password' => Hash::make('password'), 'type' => 'admin',
        ]);
        $admin->assignRole($role);

        $packages = $this->seedPackages();
        [$router] = $this->seedNetwork();

        // [name, phone, package index, subscription status]
        $roster = [
            ['Wanjiru Kamau',   '254712000101', 2, 'active'],
            ['Otieno Odhiambo', '254712000102', 1, 'active'],
            ['Achieng Auma',    '254712000103', 0, 'active'],
            ['Kipchoge Kirui',  '254712000104', 3, 'active'],
            ['Mwende Mutua',    '254712000105', 1, 'active'],
            ['Njoroge Maina',   '254712000106', 0, 'pending_payment'],
            ['Fatuma Hassan',   '254712000107', 2, 'pending_payment'],
            ['Brian Kariuki',   '254712000108', 1, 'suspended'],
            ['Grace Wambui',    '254712000109', 0, 'suspended'],
            ['Dennis Omondi',   '254712000110', 2, 'expired'],
        ];

        foreach ($roster as $i => [$name, $phone, $pkgIndex, $status]) {
            $username = strtolower(str_replace(' ', '.', $name));
            $package = $packages[$pkgIndex];

            $customer = Customer::create([
                'name'            => $name,
                'email'           => explode('.', $username)[0] . ($i + 1) . '@example.com',
                'phone'           => $phone,
                'address'         => 'House ' . ($i + 1) . ', Demo Estate',
                'city'            => 'Nairobi',
                'radius_username' => $username,
                'radius_password' => 'pppoe' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                'is_active'       => $status === 'active',
            ]);

            $subscription = $this->seedSubscription($customer, $package, $status);
            $this->seedBillingArtifacts($customer, $subscription, $package, $status, $i);
            $this->seedDevice($customer, $router, $status);
            $this->syncRadius($customer, $subscription, $package);
        }

        $this->seedVouchers($packages);
        $this->seedMacBindings($packages);
        $this->seedC2bLedger($packages);
        $this->seedSms();
    }

    /** Provision active PPPoE customers into RADIUS (no-op if RADIUS unreachable). */
    protected function syncRadius(Customer $customer, Subscription $subscription, Package $package): void
    {
        if ($subscription->status !== 'active') {
            return;
        }

        app(RadiusProvisioner::class)->setUser(
            $customer->radius_username,
            $customer->radius_password,
            array_filter([
                'WISPr-Bandwidth-Max-Up'   => $package->upload_speed,
                'WISPr-Bandwidth-Max-Down' => $package->download_speed,
            ]),
        );
    }

    /** A batch of hotspot day-pass vouchers, some already redeemed. */
    protected function seedVouchers(array $packages): void
    {
        $service = app(VoucherService::class);
        $vouchers = $service->generateBatch($packages[0], 30, validityDays: 1);

        foreach ($vouchers->take(8) as $i => $voucher) {
            $service->redeem($voucher->code, sprintf('AA:BB:CC:F0:00:%02X', $i + 1));
        }
    }

    /** A few MAC-bound hotspot devices. */
    protected function seedMacBindings(array $packages): void
    {
        $service = app(MacBindingService::class);

        foreach (range(1, 3) as $i) {
            $service->bind(
                sprintf('AA:BB:CC:E0:00:%02X', $i),
                null,
                $packages[1],
                'Bound hotspot device ' . $i,
            );
        }
    }

    /** @return array<int, Package> */
    protected function seedPackages(): array
    {
        $specs = [
            ['Home Lite 5Mbps',  1500, 5, 2],
            ['Home Plus 10Mbps', 2500, 10, 5],
            ['Home Pro 20Mbps',  3500, 20, 10],
            ['SME 50Mbps',       8000, 50, 25],
        ];

        return array_map(fn ($s) => Package::create([
            'name' => $s[0], 'description' => $s[0] . ' unlimited fibre',
            'price' => $s[1], 'download_speed' => $s[2], 'upload_speed' => $s[3],
            'validity_days' => 30, 'is_active' => true,
        ]), $specs);
    }

    protected function seedSubscription(Customer $customer, Package $package, string $status): Subscription
    {
        [$start, $end] = match ($status) {
            'active'          => [now()->subDays(15), now()->addDays(15)],
            'pending_payment' => [now(), now()->addDays(30)],
            'suspended'       => [now()->subDays(45), now()->subDays(15)],
            'expired'         => [now()->subDays(90), now()->subDays(60)],
        };

        return Subscription::create([
            'customer_id'       => $customer->id,
            'package_id'        => $package->id,
            'status'            => $status,
            'auto_renew'        => in_array($status, ['active'], true) && $customer->id % 2 === 0,
            'price'             => $package->price,
            'start_date'        => $start,
            'end_date'          => $end,
            'next_billing_date' => $end,
            'data_used_mb'      => $status === 'active' ? random_int(2000, 90000) : 0,
        ]);
    }

    protected function seedBillingArtifacts(Customer $customer, Subscription $subscription, Package $package, string $status, int $i): void
    {
        $amount = (float) $package->price;
        $number = 'INV-DEMO-' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT);

        $invoiceStatus = match ($status) {
            'active', 'expired' => 'paid',
            'pending_payment'   => 'pending',
            'suspended'         => 'overdue',
        };

        $invoice = Invoice::create([
            'customer_id'    => $customer->id,
            'subscription_id' => $subscription->id,
            'invoice_number' => $number,
            'amount'         => $amount,
            'tax_amount'     => round($amount * 0.16, 2),
            'total_amount'   => round($amount * 1.16, 2),
            'status'         => $invoiceStatus,
            'due_date'       => $subscription->end_date,
            'paid_at'        => $invoiceStatus === 'paid' ? $subscription->start_date : null,
        ]);

        // A completed/pending payment matching the invoice state.
        if (in_array($status, ['active', 'expired', 'pending_payment'], true)) {
            $paymentStatus = $status === 'pending_payment' ? 'pending' : 'completed';

            Payment::create([
                'invoice_id'      => $invoice->id,
                'customer_id'     => $customer->id,
                'subscription_id' => $subscription->id,
                'amount'          => $amount,
                'payment_method'  => 'mpesa',
                'transaction_id'  => 'ws_CO_DEMO' . str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                'status'          => $paymentStatus,
                'payment_details' => ['demo' => true],
                'processed_at'    => $paymentStatus === 'completed' ? $subscription->start_date : null,
            ]);

            Transaction::create([
                'customer_id'     => $customer->id,
                'subscription_id' => $subscription->id,
                'type'            => 'payment',
                'amount'          => $amount,
                'status'          => $paymentStatus === 'completed' ? 'completed' : 'pending',
                'metadata'        => ['package' => $package->name],
            ]);
        }
    }

    /** @return array<int, Router> */
    protected function seedNetwork(): array
    {
        $pppoe = Router::create([
            'name' => 'MikroTik-CCR-01', 'ip_address' => '10.10.0.1',
            'nas_identifier' => 'ccr-01', 'type' => 'pppoe',
            'api_port' => 8728, 'api_username' => 'api', 'api_password' => 'demo',
            'location' => 'Nairobi Core', 'status' => 'active',
        ]);

        Router::create([
            'name' => 'MikroTik-Hotspot-01', 'ip_address' => '10.10.0.2',
            'nas_identifier' => 'hs-01', 'type' => 'hotspot',
            'api_port' => 8728, 'api_username' => 'api', 'api_password' => 'demo',
            'location' => 'CBD Hotspot', 'status' => 'active',
        ]);

        $pool = IpPool::create([
            'router_id' => $pppoe->id, 'name' => 'PPPoE Pool',
            'network' => '10.20.0.0', 'netmask' => '255.255.255.0',
            'gateway' => '10.20.0.1', 'range_start' => '10.20.0.10',
            'range_end' => '10.20.0.250', 'type' => 'dynamic', 'status' => 'active',
        ]);

        foreach (range(10, 14) as $n) {
            IpAddress::create([
                'ip_pool_id' => $pool->id, 'address' => "10.20.0.{$n}",
                'type' => 'dynamic', 'status' => 'available',
            ]);
        }

        return [$pppoe, $pool];
    }

    protected function seedDevice(Customer $customer, Router $router, string $status): void
    {
        Device::create([
            'customer_id' => $customer->id,
            'router_id'   => $router->id,
            'mac_address' => sprintf('AA:BB:CC:%02X:%02X:%02X', random_int(0, 255), random_int(0, 255), random_int(0, 255)),
            'hostname'    => $customer->radius_username . '-cpe',
            'type'        => 'cpe',
            'auth_type'   => 'pppoe',
            'username'    => $customer->radius_username,
            'password'    => $customer->radius_password,
            'status'      => $status === 'active' ? 'active' : 'suspended',
            'last_seen'   => $status === 'active' ? now()->subMinutes(random_int(1, 120)) : now()->subDays(random_int(15, 60)),
        ]);
    }

    /** Central C2B ledger rows, including one UNMATCHED to demo reconciliation. */
    protected function seedC2bLedger(array $packages): void
    {
        // Matched: paid to the correct account (first customer's username).
        MpesaC2bTransaction::create([
            'trans_id' => 'RKT-DEMO-MATCH1', 'tenant_id' => $this->tenantId,
            'shortcode' => $this->shortcode, 'bill_ref' => 'wanjiru.kamau',
            'msisdn' => '254712000101', 'amount' => 3500, 'matched' => true,
            'raw' => ['TransID' => 'RKT-DEMO-MATCH1', 'TransAmount' => '3500'],
        ]);

        // Unmatched: payer typed the wrong account number — needs reconciliation.
        MpesaC2bTransaction::create([
            'trans_id' => 'RKT-DEMO-ORPHAN1', 'tenant_id' => $this->tenantId,
            'shortcode' => $this->shortcode, 'bill_ref' => 'ACC-9931',
            'msisdn' => '254712000199', 'amount' => 2500, 'matched' => false,
            'raw' => ['TransID' => 'RKT-DEMO-ORPHAN1', 'TransAmount' => '2500', 'BillRefNumber' => 'ACC-9931', 'MSISDN' => '254712000199'],
        ]);
    }

    protected function seedSms(): void
    {
        $messages = [
            ['254712000101', 'Your Home Pro 20Mbps plan is active. Welcome to Demo ISP!', 'payment_confirmation'],
            ['254712000108', 'Hi Brian, your plan expired. Pay KES 2,500 to reconnect.', 'disconnection_notice'],
            ['254712000106', 'Hi Njoroge, complete your M-Pesa payment to activate your line.', 'payment_reminder'],
        ];

        foreach ($messages as [$to, $body, $type]) {
            SMS::create([
                'recipient' => $to, 'message' => $body, 'type' => $type,
                'status' => 'sent', 'delivery_status' => 'delivered', 'sent_at' => now()->subDays(random_int(1, 5)),
            ]);
        }
    }

    // -------------------------------------------------------------------------
    // Central platform billing for the demo tenant
    // -------------------------------------------------------------------------

    protected function seedCentralBilling(): void
    {
        // Paid setup fee.
        TenantInvoice::create([
            'tenant_id' => $this->tenantId, 'plan_slug' => 'growth', 'type' => 'setup',
            'description' => 'One-off setup fee — Growth', 'amount' => 2500,
            'due_date' => now()->subMonths(2), 'status' => 'paid',
            'paid_at' => now()->subMonths(2), 'payment_method' => 'manual', 'payment_reference' => 'SETUP-DEMO',
        ]);

        // Last month: paid subscription.
        TenantInvoice::create([
            'tenant_id' => $this->tenantId, 'plan_slug' => 'growth', 'type' => 'subscription',
            'description' => 'Growth — ' . now()->subMonth()->format('M Y'), 'amount' => 4999,
            'period_start' => now()->subMonth()->startOfMonth(), 'period_end' => now()->subMonth()->endOfMonth(),
            'due_date' => now()->subMonth()->startOfMonth(), 'status' => 'paid',
            'paid_at' => now()->subMonth()->startOfMonth()->addDays(2), 'payment_method' => 'manual',
        ]);

        // This month: still pending (shows in the platform "Tenant Billing" queue).
        TenantInvoice::create([
            'tenant_id' => $this->tenantId, 'plan_slug' => 'growth', 'type' => 'subscription',
            'description' => 'Growth — ' . now()->format('M Y'), 'amount' => 4999,
            'period_start' => now()->startOfMonth(), 'period_end' => now()->endOfMonth(),
            'due_date' => now()->startOfMonth(), 'status' => 'pending',
        ]);
    }
}
