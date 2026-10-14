<?php

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->environment('local')) { throw new RuntimeException('PC lab only.'); }
tenancy()->initialize(App\Models\Tenant::findOrFail('miricho'));
$router = App\Models\Router::where('nas_identifier', 'limitless-pc-lab')->first();
if (! $router) {
    $router = app(App\Services\RouterRegistration::class)->save([
        'name' => 'Miricho MikroTik lab', 'type' => 'both', 'location' => 'PC lab',
        'description' => 'hAP lite: ether1 Safaricom, ether2 PC, ether3 XM286 PPPoE, wlan1 hotspot.',
    ]);
    $router->update(['nas_identifier' => 'limitless-pc-lab']);
}
$customer = App\Models\Customer::where('radius_username', 'miricho-pppoe-lab')->firstOrFail();
// This is the known, physically tested client. Status is refreshed from accounting.
$device = App\Models\Device::firstOrCreate(['username' => $customer->radius_username], [
    'router_id' => $router->id, 'customer_id' => $customer->id,
    'mac_address' => '04:C3:E6:67:05:26', 'ip_address' => '192.168.91.20',
    'hostname' => 'XM286 lab client', 'model' => 'XM286', 'type' => 'cpe', 'auth_type' => 'pppoe',
    'password' => $customer->radius_password, 'status' => 'active',
]);
file_put_contents(base_path('storage/app/private/radius-lab/router-enrollment/registration.json'), json_encode([
    'tenant' => 'miricho', 'router_uuid' => $router->onboarding_id,
], JSON_PRETTY_PRINT));
echo json_encode(['router' => $router->name, 'registration' => $router->onboarding_id, 'client' => $device->model, 'connection' => $router->status], JSON_PRETTY_PRINT)."\n";
