<?php

use App\Models\Customer;
use App\Models\Tenant;
use App\Services\Radius\RadiusExpiry;
use Carbon\Carbon;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$action = $argv[1] ?? 'status';
if (! $app->environment('local') || ! in_array($action, ['status', 'start', 'restore'], true)) {
    throw new RuntimeException('Local lab only. Usage: status|start|restore');
}
tenancy()->initialize(Tenant::findOrFail('miricho'));
$customer = Customer::where('email', 'pppoe-lab@miricho.invalid')->firstOrFail();
$subscription = $customer->subscriptions()->where('custom_attributes->lab', 'pppoe')->sole();
$path = base_path('storage/app/private/radius-lab/pppoe-expiry-test.json');
$state = is_file($path) ? json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR) : null;
if ($state && $state['subscription_id'] !== $subscription->id) {
    throw new RuntimeException('Lab subscription changed; review the saved test.');
}
if ($action === 'start') {
    $state ??= ['subscription_id' => $subscription->id, 'original_end' => $subscription->end_date->toIso8601String(), 'deadline' => null];
    $deadline = $state['deadline'] ? Carbon::parse($state['deadline']) : now()->addMinutes(5);
    $state['deadline'] = $deadline->toIso8601String();
    // Save the original entitlement before any database changes.
    file_put_contents($path, json_encode($state, JSON_PRETTY_PRINT));
} elseif ($action === 'restore') {
    if (! $state) {
        throw new RuntimeException('No saved expiry test to restore.');
    }
    $deadline = Carbon::parse($state['original_end']);
}
if (isset($deadline)) {
    app(RadiusExpiry::class)->set($customer->radius_username, $deadline);
    $subscription->update(['end_date' => $deadline, 'status' => $deadline->isFuture() ? 'active' : 'expired']);
    if ($action === 'restore') {
        $state['deadline'] = null;
        file_put_contents($path, json_encode($state, JSON_PRETTY_PRINT));
    }
}
echo json_encode([
    'subscription_id' => $subscription->id,
    'expires_nairobi' => $subscription->end_date->copy()->timezone('Africa/Nairobi')->toDateTimeString(),
    'test_armed' => ! empty($state['deadline']),
    'note' => 'Reconnect PPPoE to receive the new Session-Timeout.',
], JSON_PRETTY_PRINT).PHP_EOL;
tenancy()->end();
