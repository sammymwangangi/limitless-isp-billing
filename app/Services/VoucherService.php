<?php

namespace App\Services;

use App\Models\Package;
use App\Models\Voucher;
use App\Services\Radius\RadiusExpiry;
use App\Services\Radius\RadiusProvisioner;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VoucherService
{
    public function __construct(protected RadiusProvisioner $radius) {}

    /**
     * Generate a batch of unused vouchers for a package.
     *
     * @return Collection<int, Voucher>
     */
    public function generateBatch(Package $package, int $count, ?int $validityDays = null, ?int $expiresDays = null): Collection
    {
        $batch = 'B-'.now()->format('ymd-His');
        $validityDays ??= $package->validity_days ?? 1;

        return collect(range(1, max(1, $count)))->map(fn () => Voucher::create([
            'code' => $this->uniqueCode(),
            'package_id' => $package->id,
            'batch' => $batch,
            'price' => $package->price,
            'validity_days' => $validityDays,
            'data_cap_mb' => $package->data_cap,
            'status' => 'unused',
            'expires_at' => $expiresDays ? now()->addDays($expiresDays) : null,
        ]));
    }

    /**
     * Redeem a voucher code for a device/phone. Marks it used and provisions a
     * time + bandwidth-limited RADIUS user keyed on the voucher code.
     *
     * @return array{success: bool, message: string, voucher?: Voucher}
     */
    public function redeem(string $code, string $usedBy): array
    {
        return DB::transaction(function () use ($code, $usedBy): array {
            $voucher = Voucher::where('code', $code)->lockForUpdate()->first();

            if (! $voucher) {
                return ['success' => false, 'message' => 'Voucher not found'];
            }

            if ($voucher->status === 'used') {
                return ['success' => false, 'message' => 'Voucher already used'];
            }

            if (! $voucher->isRedeemable()) {
                return ['success' => false, 'message' => 'Voucher expired or disabled'];
            }

            $package = $voucher->package;
            $redeemedAt = now();

            try {
                $provisioned = $this->radius->setUser($voucher->code, $voucher->code, array_filter([
                    // Package speeds are Mbps; WISPr attributes require bits per second.
                    'WISPr-Bandwidth-Max-Up' => $package?->upload_speed * 1_000_000,
                    'WISPr-Bandwidth-Max-Down' => $package?->download_speed * 1_000_000,
                    'Session-Timeout' => $voucher->validity_days * 86400,
                ]));
                if ($provisioned) {
                    app(RadiusExpiry::class)->set(
                        $voucher->code, $redeemedAt->copy()->addDays($voucher->validity_days),
                    );
                }
            } catch (\Throwable) {
                $provisioned = false;
            }

            if (! $provisioned) {
                return ['success' => false, 'message' => 'Wi-Fi activation is temporarily unavailable. Your voucher has not been used. Please try again.'];
            }

            $voucher->update([
                'status' => 'used', 'used_by' => $usedBy, 'used_at' => $redeemedAt,
            ]);

            return ['success' => true, 'message' => 'Voucher redeemed', 'voucher' => $voucher->fresh()];
        });
    }

    protected function uniqueCode(): string
    {
        do {
            $code = strtoupper(Str::random(4).'-'.Str::random(4));
        } while (Voucher::where('code', $code)->exists());

        return $code;
    }
}
