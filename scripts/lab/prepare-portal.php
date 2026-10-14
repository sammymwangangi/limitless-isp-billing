<?php

use App\Models\Package;
use App\Models\Tenant;
use App\Services\VoucherService;
use Illuminate\Contracts\Console\Kernel;

// Creates one unused test voucher. No payment, redemption or SMS is sent.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$directory = base_path('storage/app/private/radius-lab');
$configuration = json_decode(file_get_contents($directory.'/config.json'), true, flags: JSON_THROW_ON_ERROR);
$tenant = Tenant::findOrFail('miricho');
$credentials = $tenant->getDarajaCredentials();
$configured = collect(['consumer_key', 'consumer_secret', 'shortcode', 'passkey'])
    ->every(fn ($key) => ! empty($credentials[$key]));
tenancy()->initialize($tenant);
$package = Package::findOrFail($configuration['package_id']);
$voucherPath = $directory.'/portal-test-voucher.txt';
if (! file_exists($voucherPath)) {
    $voucher = app(VoucherService::class)->generateBatch($package, 1)->first();
    file_put_contents($voucherPath, "Voucher: {$voucher->code}\nPhone or device ID: Redmi-lab\nUse this UNUSED voucher in the Limitless portal on the phone.\n");
}
echo json_encode([
    'tenant' => $tenant->id,
    'portal_enabled' => $tenant->getPortalSettings()['enabled'] ?? true,
    'visible_packages' => Package::where('is_active', true)->count(),
    'mpesa_configured' => $configured,
    'mpesa_environment' => $credentials['env'] ?? 'unset',
    'queue_connection' => config('queue.default'),
    'voucher_file' => $voucherPath,
], JSON_PRETTY_PRINT).PHP_EOL;
tenancy()->end();
