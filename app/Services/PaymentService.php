<?php

namespace App\Services;

use App\Exceptions\DarajaNotConfiguredException;
use App\Models\MpesaTransaction;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\Tenant;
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
            'consumer_key'    => $creds['consumer_key'],
            'consumer_secret' => $creds['consumer_secret'],
            'shortcode'       => $creds['shortcode'],
            'passkey'         => $creds['passkey'],
            'env'             => $creds['env'] ?? 'sandbox',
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
            $reference = 'SUB' . $subscription->id;

            // Get OAuth token
            $token = $this->getMpesaToken();

            if (! $token) {
                throw new \Exception('Failed to get M-Pesa token');
            }

            // Generate timestamp
            $timestamp = now()->format('YmdHis');
            $password = base64_encode($mpesa['shortcode'] . $mpesa['passkey'] . $timestamp);

            // Prepare STK Push request
            $endpoint = $this->getMpesaEndpoint('stkpush');
            Log::info('Sending STK Push request to: ' . $endpoint, [
                'tenant'    => $this->tenant->id,
                'phone'     => $phone,
                'amount'    => $amount,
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
                $invoice = \App\Models\Invoice::create([
                    'customer_id' => $subscription->customer_id,
                    'subscription_id' => $subscription->id,
                    'invoice_number' => 'INV-' . now()->format('Ymd') . '-' . str_pad((string) $subscription->id, 4, '0', STR_PAD_LEFT),
                    'amount' => $amount,
                    'tax_amount' => $amount * 0.16, // 16% VAT
                    'total_amount' => $amount * 1.16,
                    'status' => 'pending',
                    'due_date' => now()->addDays(7),
                ]);

                // Create payment record
                $payment = Payment::create([
                    'customer_id' => $subscription->customer_id,
                    'subscription_id' => $subscription->id,
                    'amount' => $amount,
                    'payment_method' => 'mpesa',
                    'transaction_id' => $checkoutRequestId,
                    'status' => 'pending',
                    'payment_details' => $data,
                ]);

                // Create transaction record
                \App\Models\Transaction::create([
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
                    'data' => $data,
                ];
            }

            Log::error('M-Pesa STK Push failed', [
                'tenant'       => $this->tenant->id,
                'response'     => $response->json(),
                'subscription' => $subscription->id,
            ]);

            return [
                'success' => false,
                'message' => 'Failed to initiate payment',
            ];

        } catch (DarajaNotConfiguredException $e) {
            // Configuration errors must surface — do not swallow them.
            Log::warning('M-Pesa payment blocked: ' . $e->getMessage());
            throw $e;
        } catch (\Exception $e) {
            Log::error('Payment initiation failed: ' . $e->getMessage());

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
                'tenant_id'           => $this->tenant->id,
                'shortcode'           => $this->mpesa()['shortcode'],
                'amount'              => $amount,
                'phone'               => $phone,
                'status'              => 'pending',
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
                'tenant'   => $this->tenant->id,
                'endpoint' => $this->getMpesaEndpoint('token'),
            ]);

            $response = Http::withBasicAuth($mpesa['consumer_key'], $mpesa['consumer_secret'])
                ->get($this->getMpesaEndpoint('token'));

            $data = $response->json();

            if ($response->successful()) {
                return $data['access_token'] ?? null;
            }

            Log::error('M-Pesa token request failed', ['response' => $data]);

            return null;
        } catch (\Exception $e) {
            Log::error('Failed to get M-Pesa token: ' . $e->getMessage());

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
            $phone = '254' . substr($phone, 1);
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
        ];

        return $baseUrl . $endpoints[$type];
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

            $token = $this->getMpesaToken();

            if (! $token) {
                throw new \Exception('Failed to get M-Pesa token');
            }

            $timestamp = now()->format('YmdHis');
            $password = base64_encode($mpesa['shortcode'] . $mpesa['passkey'] . $timestamp);

            $response = Http::withToken($token)
                ->post($this->getMpesaEndpoint('status'), [
                    'BusinessShortCode' => $mpesa['shortcode'],
                    'Password' => $password,
                    'Timestamp' => $timestamp,
                    'CheckoutRequestID' => $payment->transaction_id,
                ]);

            if ($response->successful()) {
                $data = $response->json();

                // Update payment status based on response
                $resultCode = $data['ResultCode'] ?? null;
                $status = (string) $resultCode === '0' ? 'completed' : 'failed';

                $payment->update([
                    'status' => $status,
                    'payment_details' => array_merge($payment->payment_details ?? [], ['status_check' => $data]),
                ]);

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
            Log::error('Payment status check failed: ' . $e->getMessage());

            return [
                'success' => false,
                'message' => 'Failed to check payment status',
            ];
        }
    }
}
