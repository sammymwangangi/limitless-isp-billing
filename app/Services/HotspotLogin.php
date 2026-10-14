<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Voucher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HotspotLogin
{
    public function enabled(): bool
    {
        return tenant('id') === config('hotspot.tenant')
            && filled(config('hotspot.login_url'))
            && filled(config('hotspot.status_url'));
    }

    public function grant(Request $request, string $type, int $id): void
    {
        $request->session()->put('hotspot_grant', [
            'tenant' => tenant('id'), 'type' => $type, 'id' => $id,
            'expires' => now()->addMinutes(15)->timestamp,
        ]);
    }

    /** Resolve only an account authorized by this browser's redemption/payment. */
    public function credentials(Request $request): ?array
    {
        $grant = $request->session()->get('hotspot_grant');
        if (! $this->enabled() || ! is_array($grant)
            || ($grant['tenant'] ?? null) !== tenant('id')
            || ($grant['expires'] ?? 0) < now()->timestamp) {
            return null;
        }

        if ($grant['type'] === 'voucher') {
            $voucher = Voucher::find($grant['id']);
            if (! $voucher || $voucher->status !== 'used' || ! $voucher->used_at
                || $voucher->used_at->copy()->addDays($voucher->validity_days)->isPast()) {
                return null;
            }
            $username = $password = $voucher->code;
        } else {
            $payment = Payment::with('subscription.customer')->find($grant['id']);
            $subscription = $payment?->subscription;
            $customer = $subscription?->customer;
            if ($payment?->status !== 'completed' || $subscription?->status !== 'active'
                || empty($subscription->custom_attributes['radius_provisioned_at'])
                || ! $subscription->end_date || $subscription->end_date->isPast()
                || ! $customer?->is_active) {
                return null;
            }
            $username = $customer->radius_username;
            $password = $customer->radius_password;
        }

        // Payment activation is queued. Do not send the phone to log in until
        // the credentials and both bandwidth replies have actually been written.
        try {
            $db = DB::connection('radius');
            $stored = $db->table('radcheck')->where('username', \App\Services\Radius\RadiusIdentity::username($username))
                ->where('attribute', 'Cleartext-Password')->value('value');
            $blocked = $db->table('radcheck')->where('username', \App\Services\Radius\RadiusIdentity::username($username))
                ->where('attribute', 'Auth-Type')->where('value', 'Reject')->exists();
            $speeds = $db->table('radreply')->where('username', \App\Services\Radius\RadiusIdentity::username($username))
                ->whereIn('attribute', ['WISPr-Bandwidth-Max-Up', 'WISPr-Bandwidth-Max-Down'])
                ->distinct()->count('attribute');
            if (! is_string($stored) || ! hash_equals($password, $stored) || $blocked || $speeds !== 2) {
                return null;
            }
        } catch (\Throwable) {
            return null;
        }

        return ['username' => $username, 'password' => $password];
    }

    public function responsePassword(string $id, string $challenge, string $password): string
    {
        return md5(hex2bin($id).$password.hex2bin($challenge));
    }
}
