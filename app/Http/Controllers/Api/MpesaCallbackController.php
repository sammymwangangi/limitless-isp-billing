<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MpesaCallbackController extends Controller
{
    public function handleCallback(Request $request)
    {
        try {
            Log::info('M-Pesa callback received', $request->all());

            $data = $request->all();
            $resultCode = $data['Body']['stkCallback']['ResultCode'] ?? null;
            $requestId = $data['Body']['stkCallback']['CheckoutRequestID'] ?? null;

            if (!$requestId) {
                return response()->json(['message' => 'Invalid callback data'], 400);
            }

            $payment = Payment::where('provider', 'mpesa')
                ->where('provider_reference', $requestId)
                ->first();

            if (!$payment) {
                return response()->json(['message' => 'Payment not found'], 404);
            }

            // Update payment status
            $status = $resultCode === 0 ? 'completed' : 'failed';
            $payment->update([
                'status' => $status,
                'meta' => array_merge($payment->meta ?? [], ['callback_data' => $data]),
            ]);

            // If payment is completed, activate the subscription
            if ($status === 'completed') {
                $subscription = $payment->subscription;
                $subscription->update([
                    'status' => 'active',
                    'start_date' => now(),
                    'end_date' => now()->addDays($subscription->package->validity_days),
                ]);

                // Trigger subscription activation
                event(new \App\Events\SubscriptionActivated($subscription));
            }

            return response()->json(['message' => 'Callback processed successfully']);

        } catch (\Exception $e) {
            Log::error('M-Pesa callback processing failed: ' . $e->getMessage());
            return response()->json(['message' => 'Failed to process callback'], 500);
        }
    }
}
