<?php

use App\Models\Customer;
use App\Models\Package;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Radius\RadiusExpiry;
use App\Services\Radius\RadiusProvisioner;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('local')) {
    throw new RuntimeException('Local lab only.');
}
tenancy()->initialize(Tenant::findOrFail('miricho'));
$radius = app(RadiusProvisioner::class);
if (! $radius->available()) {
    throw new RuntimeException('RADIUS database is unavailable.');
}
[$customer, $subscription] = DB::transaction(function () {
    // Hidden from the public purchase page; this is complimentary lab access.
    $package = Package::firstOrCreate(['name' => 'PPPoE lab - complimentary'], [
        'description' => 'Isolated XM286 connectivity test; no payment recorded.',
        'price' => 0, 'download_speed' => 5,
        'upload_speed' => 2, 'validity_days' => 1, 'is_active' => false,
    ]);
    $customer = Customer::firstOrCreate(['email' => 'pppoe-lab@miricho.invalid'], [
        'name' => 'XM286 PPPoE Lab', 'address' => 'Local lab', 'city' => 'Lab',
        'radius_username' => 'miricho-pppoe-lab',
        'radius_password' => bin2hex(random_bytes(8)), 'is_active' => true,
    ]);
    // Re-running preparation does not renew the test or change credentials.
    $subscription = Subscription::firstOrCreate([
        'customer_id' => $customer->id, 'package_id' => $package->id,
    ], [
        'status' => 'active', 'price' => 0, 'auto_renew' => false,
        'start_date' => now(), 'end_date' => now()->addDay(),
        'next_billing_date' => now()->addDay(),
        'data_used_mb' => 0, 'custom_attributes' => ['lab' => 'pppoe'],
    ]);
    return [$customer, $subscription];
});
if ($subscription->end_date->isPast() || $subscription->status !== 'active') {
    throw new RuntimeException('Existing lab subscription has expired or is inactive; review before renewing.');
}
if (! $radius->setUser($customer->radius_username, $customer->radius_password, [
    'Service-Type' => 'Framed-User', 'Framed-Protocol' => 'PPP',
    'Mikrotik-Rate-Limit' => '2M/5M', 'Acct-Interim-Interval' => 60,
])) {
    throw new RuntimeException('RADIUS provisioning failed.');
}
app(RadiusExpiry::class)->set($customer->radius_username, $subscription->end_date);
$directory = base_path('storage/app/private/radius-lab');
file_put_contents($directory.'/pppoe-access-login.txt',
    "XM286 PPPoE lab\nUsername: {$customer->radius_username}\nPassword: {$customer->radius_password}\n");
file_put_contents($directory.'/pppoe-probe.json', json_encode([
    'username' => $customer->radius_username, 'password' => $customer->radius_password,
]));
echo json_encode([
    'customer_id' => $customer->id, 'subscription_id' => $subscription->id,
    'expires_nairobi' => $subscription->end_date->copy()->timezone('Africa/Nairobi')->toDateTimeString(),
    'download_mbps' => 5, 'upload_mbps' => 2,
    'credentials_file' => 'storage/app/private/radius-lab/pppoe-access-login.txt',
    'payment_created' => false,
], JSON_PRETTY_PRINT).PHP_EOL;
tenancy()->end();
