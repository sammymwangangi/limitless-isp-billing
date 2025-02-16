<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PaymentService
{
    protected $config;

    public function __construct()
    {
        $this->config = [
            'mpesa' => [
                'consumer_key' => config('services.mpesa.consumer_key'),
                'consumer_secret' => config('services.mpesa.consumer_secret'),
                'shortcode' => config('services.mpesa.shortcode'),
                'passkey' => config('services.mpesa.passkey'),
                'env' => config('services.mpesa.env', 'sandbox'),
            ]
        ];
    }

    /**
     * Initialize M-Pesa STK Push payment
     */
    public function initiateMpesaPayment(Subscription $subscription): array
    {
        try {
            $amount = $subscription->package->price;
            $phone = $this->formatPhoneNumber($subscription->customer->phone);
            $reference = 'SUB' . $subscription->id;
            
            // Get OAuth token
            $token = $this->getMpesaToken();
            
            if (!$token) {
                throw new \Exception('Failed to get M-Pesa token');
            }

            // Generate timestamp
            $timestamp = now()->format('YmdHis');
            $password = base64_encode($this->config['mpesa']['shortcode'] . $this->config['mpesa']['passkey'] . $timestamp);

            // Prepare STK Push request
            $endpoint = $this->getMpesaEndpoint('stkpush');
            Log::info('Sending STK Push request to: ' . $endpoint, [
                'phone' => $phone,
                'amount' => $amount,
                'reference' => $reference
            ]);

            $response = Http::withToken($token)
                ->post($endpoint, [
                    'BusinessShortCode' => $this->config['mpesa']['shortcode'],
                    'Password' => $password,
                    'Timestamp' => $timestamp,
                    'TransactionType' => 'CustomerPayBillOnline',
                    'Amount' => (int) $amount, // M-Pesa sandbox requires integer amounts
                    'PartyA' => $phone,
                    'PartyB' => $this->config['mpesa']['shortcode'],
                    'PhoneNumber' => $phone,
                    'CallBackURL' => config('services.mpesa.callback_url', 'https://example.com/api/mpesa/callback'),
                    'AccountReference' => $reference,
                    'TransactionDesc' => "Payment for {$subscription->package->name}",
                ]);

            if ($response->successful()) {
                $data = $response->json();
                
                // Create invoice record
                $invoice = \App\Models\Invoice::create([
                    'customer_id' => $subscription->customer_id,
                    'subscription_id' => $subscription->id,
                    'invoice_number' => 'INV-' . now()->format('Ymd') . '-' . str_pad($subscription->id, 4, '0', STR_PAD_LEFT),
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
                    'transaction_id' => $data['CheckoutRequestID'] ?? Str::uuid(),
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

                return [
                    'success' => true,
                    'message' => 'Payment initiated successfully',
                    'data' => $data,
                ];
            }

            Log::error('M-Pesa STK Push failed', [
                'response' => $response->json(),
                'subscription' => $subscription->id,
            ]);

            return [
                'success' => false,
                'message' => 'Failed to initiate payment',
            ];

        } catch (\Exception $e) {
            Log::error('Payment initiation failed: ' . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Failed to initiate payment',
            ];
        }
    }

    /**
     * Get M-Pesa OAuth token
     */
    protected function getMpesaToken(): ?string
    {
        try {
            $key = $this->config['mpesa']['consumer_key'];
            $secret = $this->config['mpesa']['consumer_secret'];
            
            Log::info('Getting M-Pesa token...', [
                'endpoint' => $this->getMpesaEndpoint('token')
            ]);

            $response = Http::withBasicAuth($key, $secret)
                ->get($this->getMpesaEndpoint('token'));

            $data = $response->json();
            Log::info('M-Pesa token response:', ['response' => $data]);

            if ($response->successful()) {
                return $data['access_token'] ?? null;
            }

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
     * Get M-Pesa API endpoint based on environment
     */
    protected function getMpesaEndpoint(string $type): string
    {
        $baseUrl = $this->config['mpesa']['env'] === 'production'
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
     * Check payment status
     */
    public function checkPaymentStatus(Payment $payment): array
    {
        if ($payment->provider !== 'mpesa') {
            return ['success' => false, 'message' => 'Unsupported payment provider'];
        }

        try {
            $token = $this->getMpesaToken();
            
            if (!$token) {
                throw new \Exception('Failed to get M-Pesa token');
            }

            $timestamp = now()->format('YmdHis');
            $password = base64_encode($this->config['mpesa']['shortcode'] . $this->config['mpesa']['passkey'] . $timestamp);

            $response = Http::withToken($token)
                ->post($this->getMpesaEndpoint('status'), [
                    'BusinessShortCode' => $this->config['mpesa']['shortcode'],
                    'Password' => $password,
                    'Timestamp' => $timestamp,
                    'CheckoutRequestID' => $payment->provider_reference,
                ]);

            if ($response->successful()) {
                $data = $response->json();
                
                // Update payment status based on response
                $resultCode = $data['ResultCode'] ?? null;
                $status = $resultCode === '0' ? 'completed' : 'failed';
                
                $payment->update([
                    'status' => $status,
                    'meta' => array_merge($payment->meta ?? [], ['status_check' => $data]),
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
