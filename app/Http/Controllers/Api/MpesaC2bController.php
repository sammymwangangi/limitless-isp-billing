<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MpesaC2bTransaction;
use App\Models\Tenant;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Handles M-Pesa C2B (paybill/till) callbacks. Unlike STK, a C2B payment carries
 * no CheckoutRequestID we issued — the tenant is resolved from the BusinessShortCode
 * it was paid into. Every confirmation is recorded centrally before settlement so
 * nothing is lost even when we cannot attribute it.
 */
class MpesaC2bController extends Controller
{
    /**
     * Safaricom's pre-payment validation (only invoked when external validation is
     * enabled on the shortcode). Accept if the shortcode belongs to a tenant.
     */
    public function validation(Request $request)
    {
        $data = $request->all();
        $tenant = Tenant::resolveByMpesaShortcode((string) ($data['BusinessShortCode'] ?? ''));

        if (! $tenant) {
            Log::warning('C2B validation for unknown shortcode', [
                'shortcode' => $data['BusinessShortCode'] ?? null,
            ]);

            return response()->json(['ResultCode' => 'C2B00011', 'ResultDesc' => 'Invalid shortcode']);
        }

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }

    /**
     * Safaricom's post-payment confirmation. Always ack with ResultCode 0 so it is
     * not retried; do the real work idempotently on the M-Pesa receipt (TransID).
     */
    public function confirmation(Request $request)
    {
        $data = $request->all();

        Log::info('C2B confirmation received', ['payload' => $data]);

        $transId = (string) ($data['TransID'] ?? '');
        if ($transId === '') {
            return $this->ack();
        }

        $shortcode = (string) ($data['BusinessShortCode'] ?? '');
        $tenant = Tenant::resolveByMpesaShortcode($shortcode);

        // Central ledger first — idempotent on the receipt, written for every payment.
        $record = MpesaC2bTransaction::updateOrCreate(
            ['trans_id' => $transId],
            [
                'tenant_id' => $tenant?->id,
                'shortcode' => $shortcode,
                'bill_ref'  => $data['BillRefNumber'] ?? null,
                'msisdn'    => $data['MSISDN'] ?? null,
                'amount'    => $data['TransAmount'] ?? 0,
                'raw'       => $data,
            ]
        );

        if (! $tenant) {
            Log::warning('C2B confirmation: no tenant owns this shortcode', ['shortcode' => $shortcode]);

            return $this->ack();
        }

        if (! $record->matched) {
            tenancy()->initialize($tenant);

            try {
                $payment = app(PaymentService::class)->settleC2bPayment($data);

                if ($payment) {
                    $record->update(['matched' => true, 'payment_id' => $payment->id]);
                } else {
                    Log::warning('C2B payment could not be matched to a customer', [
                        'tenant'   => $tenant->id,
                        'trans_id' => $transId,
                        'bill_ref' => $data['BillRefNumber'] ?? null,
                    ]);
                }
            } catch (\Throwable $e) {
                Log::error('C2B settlement failed: ' . $e->getMessage(), [
                    'tenant'   => $tenant->id,
                    'trans_id' => $transId,
                ]);
            } finally {
                tenancy()->end();
            }
        }

        return $this->ack();
    }

    protected function ack()
    {
        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
