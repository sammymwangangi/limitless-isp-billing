<?php

use App\Models\Customer;
use App\Models\MpesaTransaction;
use App\Models\Tenant;
use App\Models\Payment;
use App\Events\SubscriptionActivated;
use App\Services\PaymentService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;

require __DIR__.'/payment-environment.php';
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$tenant = Tenant::findOrFail('miricho');
if (! $app->environment('local') || ($tenant->getDarajaCredentials()['env'] ?? '') !== 'sandbox') {
    throw new RuntimeException('Local Miricho sandbox only.');
}
tenancy()->initialize($tenant);
try {
    $subscription = Customer::where('email', 'pppoe-lab@miricho.invalid')->firstOrFail()
        ->subscriptions()->where('custom_attributes->lab', 'pppoe')->sole();
    $payment = $subscription->payments()->latest('id')->firstOrFail();
    $registry = MpesaTransaction::where('tenant_id', $tenant->id)
        ->where('checkout_request_id', $payment->transaction_id)->firstOrFail();
    $report = [
        'payment_id' => $payment->id, 'payment_status' => $payment->status,
        'registry_status' => $registry->status, 'registry_result_code' => $registry->result_code,
        'callback_received' => isset($payment->payment_details['callback_data']),
        'callback_matches_runtime' => config('services.mpesa.callback_url') === ($labRuntime['callback_url'] ?? null),
    ];
    if (($argv[1] ?? '') === 'probe-callback') {
        if ($payment->status !== 'completed') {
            throw new RuntimeException('Transport probe requires an already completed payment.');
        }
        $before = $subscription->end_date->toIso8601String();
        $options = [];
        if (isset($argv[2])) {
            if (! filter_var($argv[2], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                throw new RuntimeException('Probe resolver override must be an IPv4 address.');
            }
            $host = parse_url($labRuntime['callback_url'], PHP_URL_HOST);
            $options = ['curl' => [CURLOPT_RESOLVE => ["{$host}:443:{$argv[2]}"]]];
        }
        try {
        $response = Http::withOptions($options)->timeout(30)->post($labRuntime['callback_url'], [
            'Body' => ['stkCallback' => ['CheckoutRequestID' => $payment->transaction_id, 'ResultCode' => 0]],
        ]);
        $report['transport_probe'] = ['http_status' => $response->status(),
            'message' => $response->json('message'),
            'expiry_unchanged' => $subscription->fresh()->end_date->toIso8601String() === $before];
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            $report['transport_probe'] = ['connection_failed' => true];
        }
    }
    if (in_array($argv[1] ?? '', ['query', 'reconcile'], true)) {
        // Query Safaricom without changing payment status or manufacturing a callback.
        $service = new class($tenant) extends PaymentService {
            public function queryOnly(string $checkout): array
            {
                $credentials = $this->mpesa();
                $token = $this->getMpesaToken();
                if (! $token) { throw new RuntimeException('No gateway token.'); }
                $timestamp = now()->format('YmdHis');
                $response = Http::withToken($token)->timeout(30)->post($this->getMpesaEndpoint('status'), [
                    'BusinessShortCode' => $credentials['shortcode'],
                    'Password' => base64_encode($credentials['shortcode'].$credentials['passkey'].$timestamp),
                    'Timestamp' => $timestamp, 'CheckoutRequestID' => $checkout,
                ]);
                return ['http_status' => $response->status(),
                    'response_code' => $response->json('ResponseCode'),
                    'result_code' => $response->json('ResultCode'),
                    'result_description' => $response->json('ResultDesc'),
                    'error_code' => $response->json('errorCode'),
                    'error_message' => $response->json('errorMessage')];
            }
        };
        $report['gateway'] = $service->queryOnly($payment->transaction_id);
        if (($argv[1] ?? '') === 'reconcile') {
            $gateway = $report['gateway'];
            if ($gateway['http_status'] !== 200 || (string) $gateway['response_code'] !== '0'
                || (string) $gateway['result_code'] !== '0'
                || (float) $payment->amount !== 1.0 || (float) $registry->amount !== 1.0
                || $subscription->package->name !== 'PPPoE lab renewal - KES 1') {
                throw new RuntimeException('Reconciliation requires gateway-confirmed success for the KES 1 PPPoE lab payment.');
            }
            $report['reconciliation'] = DB::transaction(function () use ($payment, $registry, $gateway) {
                $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                if ($locked->status === 'completed') { return 'already_completed'; }
                if ($locked->status !== 'pending' || $registry->fresh()->status !== 'pending') {
                    throw new RuntimeException('Only a pending payment can be reconciled.');
                }
                $subscription = $locked->subscription()->lockForUpdate()->firstOrFail();
                if ($subscription->end_date->isFuture()) {
                    throw new RuntimeException('Subscription was already extended; review before reconciliation.');
                }
                $now = now();
                $locked->update(['status' => 'completed', 'processed_at' => $now,
                    'payment_details' => array_merge($locked->payment_details ?? [], [
                        'lab_gateway_reconciliation' => ['verified_at' => $now->toIso8601String(),
                            'source' => 'authenticated_stk_query', 'result' => $gateway],
                    ])]);
                $registry->update(['status' => 'completed', 'result_code' => 0]);
                $end = $now->copy()->addDays($subscription->package->validity_days);
                $subscription->update(['status' => 'active', 'start_date' => $now,
                    'end_date' => $end, 'last_billing_date' => $now, 'next_billing_date' => $end]);
                DB::afterCommit(fn () => event(new SubscriptionActivated($subscription)));
                return 'gateway_verified_and_activation_queued';
            });
        }
    }
    echo json_encode($report, JSON_PRETTY_PRINT).PHP_EOL;
} finally {
    tenancy()->end();
}
