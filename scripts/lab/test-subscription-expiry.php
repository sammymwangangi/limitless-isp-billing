<?php

use App\Models\Payment;
use App\Models\Tenant;
use App\Services\Radius\RadiusExpiry;
use Carbon\Carbon;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$action = $argv[1] ?? 'status';
if (! in_array($action, ['prepare', 'start', 'restore', 'status'], true)) {
    exit("Usage: php scripts/lab/test-subscription-expiry.php prepare|start|restore|status\n");
}
$tenant = Tenant::findOrFail('miricho');
if (! $app->environment('local') || ($tenant->getDarajaCredentials()['env'] ?? null) !== 'sandbox') {
    throw new RuntimeException('This test is restricted to the local Miricho sandbox.');
}
$backupPath = base_path('storage/app/private/radius-lab/subscription-expiry-test.json');
tenancy()->initialize($tenant);
$payment = Payment::with('subscription.customer', 'subscription.package')
    ->where('status', 'completed')->where('payment_method', 'mpesa')
    ->whereHas('subscription.package', fn ($query) => $query->where('name', 'Lab payment test - KES 1'))
    ->latest('id')->firstOrFail();
$subscription = $payment->subscription;
$state = is_file($backupPath) ? json_decode(file_get_contents($backupPath), true, flags: JSON_THROW_ON_ERROR) : null;
if ($state && $state['subscription_id'] !== $subscription->id) {
    throw new RuntimeException('A newer purchase exists. Review the saved test before targeting a different subscription.');
}
if ($action !== 'status' && ! $state) {
    $purchasedAt = $subscription->last_billing_date;
    if (! $purchasedAt) {
        throw new RuntimeException('Purchase timestamp missing; cannot reconstruct the lab entitlement.');
    }
    $state = [
        'subscription_id' => $subscription->id,
        'before' => $subscription->only(['start_date', 'end_date', 'status']),
        // The old DATE columns lost the clock time. This lab entitlement is
        // restored to a full purchased day, using the preserved activation time.
        'restore_start' => $purchasedAt->toIso8601String(),
        'restore_end' => $purchasedAt->copy()->addDays($subscription->package->validity_days)->toIso8601String(),
        'test_deadline' => null,
    ];
    file_put_contents($backupPath, json_encode($state, JSON_PRETTY_PRINT));
}
if ($action === 'prepare' || $action === 'restore') {
    if ($action === 'prepare' && $state['test_deadline']) {
        throw new RuntimeException('A test is already armed. Use restore explicitly.');
    }
    $end = Carbon::parse($state['restore_end']);
    app(RadiusExpiry::class)->set($subscription->customer->radius_username, $end);
    $subscription->update([
        'start_date' => Carbon::parse($state['restore_start']), 'end_date' => $end,
        'status' => $end->isFuture() ? 'active' : 'expired',
    ]);
    $state['test_deadline'] = null;
    file_put_contents($backupPath, json_encode($state, JSON_PRETTY_PRINT));
} elseif ($action === 'start') {
    // Re-running start must not extend an already armed test.
    $deadline = $state['test_deadline'] ? Carbon::parse($state['test_deadline']) : now()->addMinutes(5);
    app(RadiusExpiry::class)->set($subscription->customer->radius_username, $deadline);
    $subscription->update(['end_date' => $deadline, 'status' => $deadline->isFuture() ? 'active' : 'expired']);
    $state['test_deadline'] = $deadline->toIso8601String();
    file_put_contents($backupPath, json_encode($state, JSON_PRETTY_PRINT));
}
$subscription->refresh();
echo json_encode([
    'action' => $action, 'subscription_id' => $subscription->id,
    'status' => $subscription->status,
    'expires_nairobi' => $subscription->end_date->copy()->timezone('Africa/Nairobi')->format('Y-m-d H:i:s T'),
    'test_armed' => ! empty($state['test_deadline']),
    'note' => 'A new router login is required to receive the current remaining-time limit.',
], JSON_PRETTY_PRINT).PHP_EOL;
tenancy()->end();
