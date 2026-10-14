<?php

namespace App\Services;

use App\Events\SubscriptionActivated;
use App\Exceptions\DarajaNotConfiguredException;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\MpesaTransaction;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PaymentService
{
    /**
     * The tenant whose Daraja account every request in this instance transacts
     * against. Resolved once at construction — never from request input.
     */
    protected Tenant $tenant;

    /**
     * Lazily-resolved, validated Daraja credentials for {@see $tenant}.
     *
     * @var array<string, string>|null
     */
    protected ?array $mpesa = null;

    public function __construct(Tenant $tenant)
    {
        $this->tenant = $tenant;
    }

    /**
     * Build a service bound to a specific tenant (e.g. from a webhook handler
     * that has just initialized tenancy by CheckoutRequestID).
     */
    public static function forTenant(Tenant $tenant): self
    {
        return new self($tenant);
    }

    /**
     * Build a service bound to the currently-initialized tenant. Used by the
     * container binding so Filament actions and `app(PaymentService::class)`
     * always operate on the active ISP.
     */
    public static function forCurrentTenant(): self
    {
        $tenant = tenant();

        if (! $tenant instanceof Tenant) {
            throw new \RuntimeException(
                'PaymentService requires an active tenant context; none was initialized.'
            );
        }

        return new self($tenant);
    }

    /**
     * Resolve and validate this tenant's Daraja credentials. Fails loudly — we
     * never fall back to a shared platform account.
     *
     * @return array<string, string>
     */
    protected function mpesa(): array
    {
        if ($this->mpesa !== null) {
            return $this->mpesa;
        }

        $creds = $this->tenant->getDarajaCredentials();

        $required = ['consumer_key', 'consumer_secret', 'shortcode', 'passkey'];
        $missing = array_values(array_filter(
            $required,
            fn (string $key) => empty($creds[$key] ?? null)
        ));

        if ($missing !== []) {
            throw DarajaNotConfiguredException::forTenant($this->tenant->id, $missing);
        }

        return $this->mpesa = [
            'consumer_key' => $creds['consumer_key'],
            'consumer_secret' => $creds['consumer_secret'],
            'shortcode' => $creds['shortcode'],
            'passkey' => $creds['passkey'],
            'env' => $creds['env'] ?? 'sandbox',
        ];
    }

    /**
     * Verify the tenant's Daraja credentials by attempting an OAuth token.
     * Returns false on missing credentials or any auth failure — never throws.
     */
    public function verifyConnection(): bool
    {
        try {
            return $this->getMpesaToken() !== null;
        } catch (DarajaNotConfiguredException) {
            return false;
        }
    }

    /**
     * Initialize M-Pesa STK Push payment for the active tenant.
     */
    public function initiateMpesaPayment(Subscription $subscription): array
    {
        try {
            $mpesa = $this->mpesa();

            $amount = $subscription->package->price;
            $phone = $this->formatPhoneNumber($subscription->customer->phone);
            $reference = 'SUB'.$subscription->id;

            // Get OAuth token
            $token = $this->getMpesaToken();

            if (! $token) {
                throw new \Exception('Failed to get M-Pesa token');
            }

            // Generate timestamp
            $timestamp = now()->format('YmdHis');
            $password = base64_encode($mpesa['shortcode'].$mpesa['passkey'].$timestamp);

            // Prepare STK Push request
            $endpoint = $this->getMpesaEndpoint('stkpush');
            Log::info('Sending STK Push request to: '.$endpoint, [
                'tenant' => $this->tenant->id,
                'phone' => $phone,
                'amount' => $amount,
                'reference' => $reference,
            ]);

            $response = Http::withToken($token)
                ->post($endpoint, [
                    'BusinessShortCode' => $mpesa['shortcode'],
                    'Password' => $password,
                    'Timestamp' => $timestamp,
                    'TransactionType' => 'CustomerPayBillOnline',
                    'Amount' => (int) $amount, // M-Pesa sandbox requires integer amounts
                    'PartyA' => $phone,
                    'PartyB' => $mpesa['shortcode'],
                    'PhoneNumber' => $phone,
                    'CallBackURL' => config('services.mpesa.callback_url', 'https://example.com/api/mpesa/callback'),
                    'AccountReference' => $reference,
                    'TransactionDesc' => "Payment for {$subscription->package->name}",
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $checkoutRequestId = $data['CheckoutRequestID'] ?? (string) Str::uuid();

                // Create invoice record
                $invoice = Invoice::create([
                    'customer_id' => $subscription->customer_id,
                    'subscription_id' => $subscription->id,
                    'invoice_number' => 'INV-'.now()->format('Ymd').'-'.str_pad((string) $subscription->id, 4, '0', STR_PAD_LEFT),
                    'amount' => $amount,
                    // The package price is the amount presented to and charged
                    // by M-Pesa; an invoice must not total more than its prompt.
                    'tax_amount' => 0,
                    'total_amount' => $amount,
                    'status' => 'pending',
                    'due_date' => now()->addDays(7),
                ]);

                // Create payment record
                $payment = Payment::create([
                    'invoice_id' => $invoice->id,
                    'customer_id' => $subscription->customer_id,
                    'subscription_id' => $subscription->id,
                    'amount' => $amount,
                    'payment_method' => 'mpesa',
                    'transaction_id' => $checkoutRequestId,
                    'status' => 'pending',
                    'payment_details' => $data,
                ]);

                // Create transaction record
                Transaction::create([
                    'customer_id' => $subscription->customer_id,
                    'subscription_id' => $subscription->id,
                    'type' => 'payment',
                    'amount' => $amount,
                    'status' => 'pending',
                    'metadata' => [
                        'payment_id' => $payment->id,
                        'invoice_id' => $invoice->id,
                        'payment_method' => 'mpesa',
                    ],
                ]);

                // Register the CheckoutRequestID → tenant mapping on the CENTRAL
                // connection so the (tenant-less) callback can attribute this
                // payment to exactly this tenant. See MpesaCallbackController.
                $this->registerCentralTransaction($checkoutRequestId, $data, $amount, $phone);

                return [
                    'success' => true,
                    'message' => 'Payment initiated successfully',
                    'payment_id' => $payment->id,
                    'checkout_request_id' => $checkoutRequestId,
                    'data' => $data,
                ];
            }

            Log::error('M-Pesa STK Push failed', [
                'tenant' => $this->tenant->id,
                'response' => $response->json(),
                'subscription' => $subscription->id,
            ]);

            return [
                'success' => false,
                'message' => 'Failed to initiate payment',
            ];

        } catch (DarajaNotConfiguredException $e) {
            // Configuration errors must surface — do not swallow them.
            Log::warning('M-Pesa payment blocked: '.$e->getMessage());
            throw $e;
        } catch (\Exception $e) {
            Log::error('Payment initiation failed: '.$e->getMessage());

            return [
                'success' => false,
                'message' => 'Failed to initiate payment',
            ];
        }
    }

    /**
     * Write the central registry row that links this CheckoutRequestID to the
     * active tenant and the Paybill it was charged on.
     */
    protected function registerCentralTransaction(
        string $checkoutRequestId,
        array $data,
        float $amount,
        string $phone
    ): void {
        MpesaTransaction::updateOrCreate(
            ['checkout_request_id' => $checkoutRequestId],
            [
                'merchant_request_id' => $data['MerchantRequestID'] ?? null,
                'tenant_id' => $this->tenant->id,
                'shortcode' => $this->mpesa()['shortcode'],
                'amount' => $amount,
                'phone' => $phone,
                'status' => 'pending',
            ]
        );
    }

    /**
     * Get M-Pesa OAuth token for the active tenant.
     */
    protected function getMpesaToken(): ?string
    {
        try {
            $mpesa = $this->mpesa();

            Log::info('Getting M-Pesa token...', [
                'tenant' => $this->tenant->id,
                'endpoint' => $this->getMpesaEndpoint('token'),
            ]);

            $response = Http::withBasicAuth($mpesa['consumer_key'], $mpesa['consumer_secret'])
                ->connectTimeout(5)->timeout(20)
                ->get($this->getMpesaEndpoint('token'));

            $data = $response->json();

            if ($response->successful()) {
                return $data['access_token'] ?? null;
            }

            Log::error('M-Pesa token request failed', ['response' => $data]);

            return null;
        } catch (\Exception $e) {
            Log::error('Failed to get M-Pesa token: '.$e->getMessage());

            return null;
        }
    }

    /**
     * Format phone number to required format (254XXXXXXXXX)
     */
    protected function formatPhoneNumber(string $phone): string
    {
        $phone = preg_replace('/[^0-9]/', '', $phone);

        if (Str::startsWith($phone, '0')) {
            $phone = '254'.substr($phone, 1);
        } elseif (Str::startsWith($phone, '+')) {
            $phone = substr($phone, 1);
        }

        return $phone;
    }

    /**
     * Get M-Pesa API endpoint based on the active tenant's environment.
     */
    protected function getMpesaEndpoint(string $type): string
    {
        $baseUrl = $this->mpesa()['env'] === 'production'
            ? 'https://api.safaricom.co.ke'
            : 'https://sandbox.safaricom.co.ke';

        $endpoints = [
            'token' => '/oauth/v1/generate?grant_type=client_credentials',
            'stkpush' => '/mpesa/stkpush/v1/processrequest',
            'status' => '/mpesa/stkpushquery/v1/query',
            'c2b_register' => '/mpesa/c2b/v1/registerurl',
        ];

        return $baseUrl.$endpoints[$type];
    }

    /**
     * Check payment status against the active tenant's Daraja account.
     */
    public function checkPaymentStatus(Payment $payment): array
    {
        if ($payment->payment_method !== 'mpesa') {
            return ['success' => false, 'message' => 'Unsupported payment provider'];
        }

        try {
            $mpesa = $this->mpesa();

            if ((string) tenant('id') !== (string) $this->tenant->id) {
                throw new \RuntimeException('Payment status requires the owning tenant context.');
            }
            $registry = MpesaTransaction::where('checkout_request_id', $payment->transaction_id)
                ->where('tenant_id', $this->tenant->id)->first();
            if (! $registry || (string) $registry->shortcode !== (string) $mpesa['shortcode']
                || (float) $registry->amount !== (float) $payment->amount) {
                throw new \RuntimeException('Payment does not match the tenant gateway registry.');
            }
            $payment->refresh();
            if (in_array($payment->status, ['completed', 'failed'], true)) {
                return ['success' => true, 'status' => $payment->status];
            }

            $token = $this->getMpesaToken();

            if (! $token) {
                throw new \Exception('Failed to get M-Pesa token');
            }

            $timestamp = now()->format('YmdHis');
            $password = base64_encode($mpesa['shortcode'].$mpesa['passkey'].$timestamp);

            $response = Http::withToken($token)->connectTimeout(5)->timeout(20)
                ->post($this->getMpesaEndpoint('status'), [
                    'BusinessShortCode' => $mpesa['shortcode'],
                    'Password' => $password,
                    'Timestamp' => $timestamp,
                    'CheckoutRequestID' => $payment->transaction_id,
                ]);

            if ($response->successful()) {
                $data = $response->json();

                // Only an explicit success may activate service. Missing fields,
                // in-progress results and gateway errors remain pending for retry.
                if (! is_array($data) || ! in_array($data['ResponseCode'] ?? null, [0, '0'], true)
                    || ! in_array($data['ResultCode'] ?? null, [0, '0'], true)
                    || (isset($data['CheckoutRequestID']) && $data['CheckoutRequestID'] !== $payment->transaction_id)) {
                    return ['success' => false, 'status' => $payment->fresh()->status,
                        'message' => 'Gateway has not confirmed successful payment'];
                }

                // The callback locks this same row. A concurrent or late callback
                // cannot activate twice, and query evidence is kept as query evidence.
                $status = DB::transaction(function () use ($payment, $registry, $data) {
                    $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                    if ($locked->status !== 'pending') {
                        return $locked->status;
                    }
                    if ($registry->fresh()->status !== 'pending') {
                        throw new \RuntimeException('Conflicting central payment status requires review.');
                    }
                    $subscription = $locked->subscription()->lockForUpdate()->firstOrFail();
                    $now = now();
                    $locked->update(['status' => 'completed', 'processed_at' => $now,
                        'payment_details' => array_merge($locked->payment_details ?? [], [
                            'status_check' => $data, 'reconciled_at' => $now->toIso8601String(),
                        ])]);
                    $registry->update(['status' => 'completed', 'result_code' => 0]);
                    $end = $now->copy()->addDays($subscription->package->validity_days);
                    $subscription->update(['status' => 'active', 'start_date' => $now,
                        'end_date' => $end, 'last_billing_date' => $now, 'next_billing_date' => $end]);
                    DB::afterCommit(fn () => event(new SubscriptionActivated($subscription)));

                    return 'completed';
                });

                return [
                    'success' => true,
                    'status' => $status,
                    'data' => $data,
                ];
            }

            return [
                'success' => false,
                'message' => 'Failed to check payment status',
            ];

        } catch (\Exception $e) {
            Log::error('Payment status check failed: '.$e->getMessage());

            return [
                'success' => false,
                'message' => 'Failed to check payment status',
            ];
        }
    }

    /**
     * Register this tenant's C2B validation + confirmation URLs with Safaricom so
     * paybill payments to their shortcode are delivered to us.
     */
    public function registerC2bUrls(): array
    {
        $mpesa = $this->mpesa();

        $confirmation = config('services.mpesa.c2b_confirmation_url');
        $validation = config('services.mpesa.c2b_validation_url');

        if (empty($confirmation) || empty($validation)) {
            return ['success' => false, 'message' => 'C2B URLs are not configured'];
        }

        $token = $this->getMpesaToken();

        if (! $token) {
            return ['success' => false, 'message' => 'Failed to get M-Pesa token'];
        }

        $response = Http::withToken($token)->post($this->getMpesaEndpoint('c2b_register'), [
            'ShortCode' => $mpesa['shortcode'],
            'ResponseType' => 'Completed', // complete the payment even if validation times out
            'ConfirmationURL' => $confirmation,
            'ValidationURL' => $validation,
        ]);

        return [
            'success' => $response->successful(),
            'data' => $response->json(),
        ];
    }

    /**
     * Settle a C2B confirmation into this tenant's books. Matches the payer to a
     * customer (by the account number they typed, then their phone), records a
     * completed Payment, and reactivates/extends their subscription if the amount
     * covers it. Idempotent on the M-Pesa receipt (TransID). Returns the Payment
     * when matched, or null when no customer could be resolved.
     *
     * Must be called with THIS tenant's context initialized.
     */
    public function settleC2bPayment(array $data): ?Payment
    {
        $transId = (string) ($data['TransID'] ?? '');

        if ($transId === '') {
            return null;
        }

        // Idempotency: a retry of the same receipt must not double-credit.
        $existing = Payment::where('transaction_id', $transId)->first();
        if ($existing) {
            return $existing;
        }

        $customer = $this->matchC2bCustomer($data);
        if (! $customer) {
            return null; // unmatched — the central ledger still holds the record
        }

        return $this->recordC2bForCustomer($data, $customer);
    }

    /**
     * Create the tenant-side Payment for a C2B receipt attributed to a specific
     * customer, activating/renewing their subscription when the amount covers it.
     * Idempotent on the receipt. Shared by automatic matching and by the manual
     * reconciliation of orphaned payments.
     */
    public function recordC2bForCustomer(array $data, Customer $customer): Payment
    {
        $transId = (string) ($data['TransID'] ?? '');
        $amount = (float) ($data['TransAmount'] ?? 0);

        $existing = Payment::where('transaction_id', $transId)->first();
        if ($existing) {
            return $existing;
        }

        $subscription = $customer->subscriptions()
            ->whereIn('status', ['pending_payment', 'suspended', 'expired', 'active'])
            ->latest()
            ->first();

        $payment = Payment::create([
            'customer_id' => $customer->id,
            'subscription_id' => $subscription?->id,
            'amount' => $amount,
            'payment_method' => 'mpesa_c2b',
            'transaction_id' => $transId,
            'status' => 'completed',
            'payment_details' => $data,
            'processed_at' => now(),
        ]);

        // Activate/renew when the payment covers a subscription awaiting payment.
        if (
            $subscription
            && in_array($subscription->status, ['pending_payment', 'suspended', 'expired'], true)
            && $subscription->package
            && $amount >= (float) $subscription->price
        ) {
            $validityDays = $subscription->package->validity_days;

            $subscription->update([
                'status' => 'active',
                'start_date' => now(),
                'end_date' => now()->addDays($validityDays),
                'last_billing_date' => now(),
                'next_billing_date' => now()->addDays($validityDays),
            ]);

            event(new SubscriptionActivated($subscription));
        }

        return $payment;
    }

    /**
     * Resolve the paying customer from a C2B payload: first by the account number
     * they typed (BillRefNumber → radius_username or phone), then by the paying
     * MSISDN.
     */
    protected function matchC2bCustomer(array $data): ?Customer
    {
        $ref = trim((string) ($data['BillRefNumber'] ?? ''));

        if ($ref !== '') {
            $customer = Customer::where('radius_username', $ref)
                ->orWhere('phone', $ref)
                ->orWhere('phone', $this->formatPhoneNumber($ref))
                ->first();

            if ($customer) {
                return $customer;
            }
        }

        $msisdn = $this->formatPhoneNumber((string) ($data['MSISDN'] ?? ''));
        if ($msisdn !== '') {
            $local = '0'.substr($msisdn, 3); // 2547XXXXXXXX -> 07XXXXXXXX

            return Customer::where('phone', $msisdn)
                ->orWhere('phone', $local)
                ->first();
        }

        return null;
    }
}
