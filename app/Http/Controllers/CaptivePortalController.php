<?php

namespace App\Http\Controllers;

use App\Exceptions\DarajaNotConfiguredException;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Subscription;
use App\Services\HotspotLogin;
use App\Services\PaymentService;
use App\Services\VoucherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CaptivePortalController extends Controller
{
    public function show(Request $request, HotspotLogin $hotspot): View|Response
    {
        if ($hotspot->enabled() && $request->has('chap_id')) {
            $challenge = $request->validate([
                'chap_id' => ['required', 'regex:/\A[0-9a-fA-F]{2}\z/'],
                'chap_challenge' => ['required', 'regex:/\A[0-9a-fA-F]{32}\z/'],
                'error' => ['nullable', 'string', 'max:500'],
            ]);
            $connectRequested = $request->session()->pull('hotspot_connect_requested', false);
            if (! empty($challenge['error'])) {
                $request->session()->flash('portal_error', 'Wi-Fi login failed: '.$challenge['error']);
            } elseif ($connectRequested
                && ($credentials = $hotspot->credentials($request))) {
                return response()->view('portal.connect', [
                    'username' => $credentials['username'],
                    'responsePassword' => $hotspot->responsePassword(
                        $challenge['chap_id'], $challenge['chap_challenge'], $credentials['password'],
                    ),
                ])->header('Cache-Control', 'no-store, private')
                    ->header('Referrer-Policy', 'no-referrer');
            }
        }

        $settings = tenant()->getPortalSettings();

        $packages = Package::query()
            ->where('is_active', true)
            ->orderBy('price')
            ->get();

        return view('portal.show', [
            'tenant' => tenant(),
            'settings' => $settings,
            'packages' => $packages,
            'mobilePaymentsConfigured' => $this->mobilePaymentsConfigured(),
            'hotspotReady' => $hotspot->credentials($request) !== null,
        ]);
    }

    public function connect(Request $request, HotspotLogin $hotspot): RedirectResponse
    {
        abort_unless($hotspot->enabled(), 404);
        if (! $hotspot->credentials($request)) {
            return redirect()->route('portal.show')->with('portal_error',
                'Your access is not ready yet. Wait a moment and try again.');
        }
        // Always obtain a fresh CHAP challenge after checkout, which can take minutes.
        $request->session()->put('hotspot_connect_requested', true);

        return redirect()->away(config('hotspot.login_url'));
    }

    public function login(Request $request, HotspotLogin $hotspot): RedirectResponse
    {
        abort_unless($hotspot->enabled(), 404);
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:128'],
            'password' => ['required', 'string', 'max:128'],
        ]);
        $customer = Customer::where('radius_username', $validated['username'])->first();
        if (! $customer || ! $customer->is_active
            || ! hash_equals((string) $customer->radius_password, $validated['password'])) {
            return redirect()->route('portal.show')->with('portal_error', 'Unable to connect. Check your access details and package validity.');
        }
        $payment = Payment::where('customer_id', $customer->id)->where('status', 'completed')
            ->whereHas('subscription', fn ($query) => $query->where('status', 'active')->where('end_date', '>', now()))
            ->latest('id')->first();
        if (! $payment) {
            return redirect()->route('portal.show')->with('portal_error', 'Unable to connect. Check your access details and package validity.');
        }
        $request->session()->regenerate();
        $hotspot->grant($request, 'payment', $payment->id);

        return redirect()->route('portal.connect');
    }

    public function checkout(Request $request, PaymentService $payments): RedirectResponse
    {
        $settings = tenant()->getPortalSettings();
        abort_unless($settings['enabled'] ?? true, 403);

        $request->merge([
            'phone' => preg_replace(
                '/[\s()\-]+/',
                '',
                (string) $request->input('phone'),
            ),
        ]);

        $validated = $request->validate([
            'package_id' => [
                'required',
                'integer',
                Rule::exists('packages', 'id')->where('is_active', true),
            ],
            'phone' => [
                'required',
                'string',
                'max:20',
                'regex:/^(?:\+?254|0)?[17]\d{8}$/',
            ],
            'terms' => [($settings['terms_enabled'] ?? false) ? 'accepted' : 'nullable'],
        ], [
            'package_id.required' => 'Choose a package before continuing.',
            'package_id.exists' => 'That package is no longer available.',
            'phone.regex' => 'Enter a valid Kenyan mobile number, for example 0712 345 678.',
            'terms.accepted' => 'Accept the network terms before continuing.',
        ]);

        $package = Package::query()
            ->where('is_active', true)
            ->findOrFail($validated['package_id']);

        if (! $this->mobilePaymentsConfigured()) {
            return back()
                ->withInput()
                ->with('portal_error', 'Mobile payment is not available right now. Please contact support.');
        }

        $phone = $this->normaliseKenyanPhone($validated['phone']);

        [$customer, $subscription] = DB::transaction(function () use ($phone, $package): array {
            $localPhone = '0'.substr($phone, 3);
            $portalEmail = "portal.{$phone}@".tenant('id').'.invalid';

            $customer = Customer::query()
                ->where(function ($query) use ($phone, $localPhone, $portalEmail): void {
                    $query
                        ->whereIn('phone', [$phone, $localPhone])
                        ->orWhere('email', $portalEmail);
                })
                ->first();

            if (! $customer) {
                $radiusUsername = 'hs'.substr($phone, -9);

                if (Customer::where('radius_username', $radiusUsername)->exists()) {
                    $radiusUsername .= strtolower(substr(bin2hex(random_bytes(2)), 0, 4));
                }

                $customer = Customer::create([
                    'name' => 'Wi-Fi customer '.substr($phone, -4),
                    'email' => $portalEmail,
                    'phone' => $phone,
                    'address' => 'Captive portal signup',
                    'city' => 'Not provided',
                    'radius_username' => $radiusUsername,
                    'radius_password' => bin2hex(random_bytes(5)),
                    'is_active' => true,
                ]);
            } elseif ($customer->phone !== $phone) {
                $customer->update(['phone' => $phone]);
            }

            $startDate = now();

            $subscription = Subscription::create([
                'customer_id' => $customer->id,
                'package_id' => $package->id,
                'status' => 'pending_payment',
                'price' => $package->price,
                'start_date' => $startDate,
                'end_date' => $startDate->copy()->addDays($package->validity_days),
                'next_billing_date' => $startDate->copy()->addDays($package->validity_days),
                'data_used_mb' => 0,
            ]);

            return [$customer, $subscription];
        });

        try {
            $result = $payments->initiateMpesaPayment($subscription);
        } catch (DarajaNotConfiguredException $exception) {
            $subscription->update(['status' => 'cancelled']);

            Log::warning('Portal checkout unavailable because Daraja is not configured', [
                'tenant' => tenant('id'),
                'package' => $package->id,
            ]);

            return back()
                ->withInput()
                ->with('portal_error', 'Mobile payment is not available right now. Please contact support.');
        }

        if (! ($result['success'] ?? false)) {
            $subscription->update(['status' => 'cancelled']);

            return back()
                ->withInput()
                ->with('portal_error', 'We could not send the M-Pesa prompt. Check the number and try again.');
        }

        $checkoutRequestId = (string) ($result['checkout_request_id'] ?? '');
        $request->session()->put('portal_checkout_id', $checkoutRequestId);

        return redirect()
            ->route('portal.show')
            ->with([
                'portal_payment_pending' => 'Check your phone and enter your M-Pesa PIN to finish.',
                'portal_selected_package_id' => $package->id,
                'portal_checkout_phone' => $customer->phone,
            ]);
    }

    public function paymentStatus(Request $request, string $checkoutRequestId, HotspotLogin $hotspot): JsonResponse
    {
        $sessionCheckoutId = (string) $request->session()->get('portal_checkout_id', '');

        abort_unless(
            $sessionCheckoutId !== '' && hash_equals($sessionCheckoutId, $checkoutRequestId),
            404,
        );

        $payment = Payment::query()
            ->with(['subscription.package'])
            ->where('payment_method', 'mpesa')
            ->where('transaction_id', $checkoutRequestId)
            ->firstOrFail();

        if ($payment->status === 'completed' && $payment->subscription?->end_date?->lte(now())) {
            if ($payment->subscription->status === 'active') {
                $payment->subscription->update(['status' => 'expired']);
            }

            return response()->json([
                'status' => 'expired',
                'message' => 'Your package has expired. Choose a package to connect again.',
                'redirect_url' => null,
            ])->header('Cache-Control', 'no-store, private');
        }

        $completed = $payment->status === 'completed'
            && $payment->subscription?->status === 'active';

        if ($completed && $hotspot->enabled()) {
            $hotspot->grant($request, 'payment', $payment->id);
            if (! $hotspot->credentials($request)) {
                return response()->json([
                    'status' => 'provisioning',
                    'message' => 'Payment received. Preparing your Wi-Fi access.',
                    'redirect_url' => null,
                ])->header('Cache-Control', 'no-store, private');
            }
        }

        $response = [
            'status' => $completed ? 'completed' : $payment->status,
            'message' => match (true) {
                $completed => 'Payment received. Your package is active.',
                $payment->status === 'failed' => 'The payment was not completed. You can try again.',
                default => 'Waiting for M-Pesa confirmation.',
            },
            'package' => $payment->subscription?->package?->name,
            'redirect_url' => $completed
                ? ($hotspot->enabled() ? route('portal.connect') : tenant()->getPortalSettings()['post_purchase_redirect_url'])
                : null,
        ];

        // Keep ownership in the session so a lost poll response can be retried.
        return response()->json($response)->header('Cache-Control', 'no-store, private');
    }

    public function redeem(Request $request, VoucherService $vouchers, HotspotLogin $hotspot): RedirectResponse
    {
        $settings = tenant()->getPortalSettings();
        abort_unless($settings['enabled'] ?? true, 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:32'],
            'identifier' => ['required', 'string', 'max:64'],
            'terms' => [($settings['terms_enabled'] ?? false) ? 'accepted' : 'nullable'],
        ]);

        $result = $vouchers->redeem(
            strtoupper(trim($validated['code'])),
            trim($validated['identifier']),
        );

        if ($result['success'] && $hotspot->enabled()) {
            $hotspot->grant($request, 'voucher', $result['voucher']->id);

            return redirect()->route('portal.connect');
        }

        return back()->with(
            $result['success'] ? 'portal_success' : 'portal_error',
            $result['message'],
        );
    }

    private function mobilePaymentsConfigured(): bool
    {
        $credentials = tenant()->getDarajaCredentials();

        return collect(['consumer_key', 'consumer_secret', 'shortcode', 'passkey'])
            ->every(fn (string $key): bool => ! empty($credentials[$key] ?? null));
    }

    private function normaliseKenyanPhone(string $phone): string
    {
        $phone = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($phone, '0')) {
            return '254'.substr($phone, 1);
        }

        if (strlen($phone) === 9) {
            return '254'.$phone;
        }

        return $phone;
    }
}
