<?php

use App\Models\Customer;
use App\Models\MpesaTransaction;
use App\Models\Package;
use App\Models\Tenant;
use App\Services\PaymentService;
use App\Services\Radius\RadiusExpiry;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/payment-environment.php';
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$action = $argv[1] ?? 'status';
$tenant = Tenant::findOrFail('miricho');
if (! $app->environment('local') || ($tenant->getDarajaCredentials()['env'] ?? '') !== 'sandbox'
    || ! in_array($action, ['prepare', 'pay', 'renew', 'status'], true)) {
    throw new RuntimeException('Local Miricho sandbox only. Usage: prepare|pay|renew [--previous-phone]|status');
}
tenancy()->initialize($tenant);
$customer = Customer::where('email', 'pppoe-lab@miricho.invalid')->firstOrFail();
$subscription = $customer->subscriptions()->where('custom_attributes->lab', 'pppoe')->sole();
if (in_array($action, ['prepare', 'pay'], true) && $subscription->payments()->exists()) {
    throw new RuntimeException('A payment attempt already exists. Check status before any retry; no new prompt sent.');
}
if ($action === 'prepare') {
    $backup = base_path('storage/app/private/radius-lab/pppoe-before-payment.json');
    if (! is_file($backup)) {
        file_put_contents($backup, json_encode($subscription->only(['id', 'package_id', 'price', 'status', 'end_date']), JSON_PRETTY_PRINT));
    }
    $package = Package::firstOrCreate(['name' => 'PPPoE lab renewal - KES 1'], [
        'description' => 'Local PPPoE payment test, hidden from Hotspot purchases.',
        'price' => 1, 'download_speed' => 5, 'upload_speed' => 2,
        'validity_days' => 1, 'is_active' => false,
    ]);
    $deadline = now()->subSecond();
    app(RadiusExpiry::class)->set($customer->radius_username, $deadline);
    $subscription->update(['package_id' => $package->id, 'price' => 1, 'status' => 'expired', 'end_date' => $deadline]);
    echo "Lab access expired. Disconnect the existing PPPoE session on MikroTik before paying.\n";
}
$previousPayment = $subscription->payments()->latest('id')->first();
if ($action === 'renew' && (! $previousPayment || $previousPayment->status !== 'completed'
    || $subscription->payments()->where('status', 'pending')->exists())) {
    throw new RuntimeException('Renewal requires a completed previous payment and no pending attempt.');
}
if (in_array($action, ['pay', 'renew'], true)) {
    if (($action === 'pay' && $subscription->status !== 'expired') || $subscription->end_date->isFuture()
        || $subscription->package->name !== 'PPPoE lab renewal - KES 1'
        || (float) $subscription->package->price !== 1.0) {
        throw new RuntimeException('Run prepare first; only the expired KES 1 lab package may be paid here.');
    }
    if ($action === 'renew' && ($argv[2] ?? '') === '--previous-phone') {
        $phone = (string) MpesaTransaction::where('tenant_id', $tenant->id)
            ->where('checkout_request_id', $previousPayment->transaction_id)->value('phone');
        if ($phone === '') { throw new RuntimeException('Previous payment phone is unavailable.'); }
    } else {
        echo "This sends one KES 1 M-Pesa prompt. Enter your Safaricom phone number (or leave blank to cancel): ";
        $phone = trim(fgets(STDIN));
    }
    if ($phone === '') { exit("Cancelled.\n"); }
    $phone = preg_replace('/[\s+()-]/', '', $phone);
    if (preg_match('/^0[17]\d{8}$/', $phone)) { $phone = '254'.substr($phone, 1); }
    if (! preg_match('/^254[17]\d{8}$/', $phone)) { exit("Invalid number; no prompt sent.\n"); }
    if ($action === 'renew') {
        // Claim this expired billing cycle before contacting the gateway. Keep
        // the marker even on timeout: an uncertain request must not be retried.
        $cycle = hash('sha256', $subscription->end_date->toIso8601String());
        $marker = base_path("storage/app/private/radius-lab/pppoe-renewal-{$subscription->id}-{$cycle}.json");
        $handle = @fopen($marker, 'x');
        if (! $handle) { throw new RuntimeException('Renewal already attempted for this expiry. Inspect status; no new prompt sent.'); }
        fwrite($handle, json_encode(['subscription_id' => $subscription->id,
            'previous_payment_id' => $previousPayment->id, 'attempted_at' => now()->toIso8601String()]));
        fclose($handle);
        $subscription->update(['status' => 'expired']);
    }
    $customer->update(['phone' => $phone]);
    $subscription->unsetRelation('customer');
    $result = PaymentService::forTenant($tenant)->initiateMpesaPayment($subscription);
    echo ($result['success'] ?? false)
        ? "Prompt requested. Approve KES 1 on your phone, then run status. Do not repeat pay.\n"
        : "Prompt request failed. Ask for diagnosis before retrying.\n";
}
$subscription->refresh();
$payment = $subscription->payments()->latest('id')->first();
echo json_encode([
    'subscription_id' => $subscription->id, 'subscription_status' => $subscription->status,
    'payment_id' => $payment?->id,
    'payment_status' => $payment?->status,
    'expires_nairobi' => $subscription->end_date->copy()->timezone('Africa/Nairobi')->toDateTimeString(),
    'radius_provisioned_at' => $subscription->custom_attributes['radius_provisioned_at'] ?? null,
], JSON_PRETTY_PRINT).PHP_EOL;
tenancy()->end();
