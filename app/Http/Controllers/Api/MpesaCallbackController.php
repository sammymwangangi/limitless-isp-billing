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
            Log::info('M-Pesa callback received', [
                'url' => $request->fullUrl(),
                'headers' => $request->headers->all(),
                'payload' => $request->all()
            ]);

            $data = $request->all();
            $resultCode = $data['Body']['stkCallback']['ResultCode'] ?? null;
            $requestId = $data['Body']['stkCallback']['CheckoutRequestID'] ?? null;

            if (!$requestId) {
                return response()->json(['message' => 'Invalid callback data'], 400);
            }

            Log::info('Searching for payment with provider_reference', ['requestId' => $requestId]);

            $payment = Payment::where('payment_method', 'mpesa')
                ->where('transaction_id', $requestId)
                ->first();

            Log::info('Payment search result', [
                'found' => $payment ? 'yes' : 'no',
                'payment_id' => $payment?->id,
                'subscription_id' => $payment?->subscription_id,
                'current_status' => $payment?->status
            ]);

            if (!$payment) {
                return response()->json(['message' => 'Payment not found'], 404);
            }

            // Update payment status
            $status = $resultCode === 0 ? 'completed' : 'failed';
            Log::info('Updating payment status', [
                'payment_id' => $payment->id,
                'old_status' => $payment->status,
                'new_status' => $status,
                'result_code' => $resultCode
            ]);

            $payment->update([
                'status' => $status,
                'payment_details' => array_merge($payment->payment_details ?? [], ['callback_data' => $data]),
            ]);

            // If payment is completed, activate the subscription
            if ($status === 'completed') {
                $subscription = $payment->subscription;
                Log::info('Activating subscription', [
                    'subscription_id' => $subscription->id,
                    'old_status' => $subscription->status,
                    'package' => $subscription->package->name,
                    'customer' => $subscription->customer->name
                ]);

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
