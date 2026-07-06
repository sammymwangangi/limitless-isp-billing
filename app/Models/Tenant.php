<?php

namespace App\Models;

use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    public static function getCustomColumns(): array
    {
        return [
            'id',
            'name',
            'slug',
            'plan',
            'trial_ends_at',
            'is_active',
            'email',
            'phone',
        ];
    }

    protected $casts = [
        'trial_ends_at' => 'datetime',
        'is_active'     => 'boolean',
        'data'          => 'array',

        // Credentials are encrypted at rest. stancl's VirtualColumn trait detects
        // these encrypted castables and stores the ciphertext inside the `data`
        // JSON column, decrypting transparently on attribute access. Do NOT cast
        // the whole `data` column — that would break VirtualColumn's encode/decode.
        'daraja'          => 'encrypted:array',
        'mobilesync'      => 'encrypted:array',
        'mikrotik'        => 'encrypted:array',
        'africas_talking' => 'encrypted:array',
    ];

    // -------------------------------------------------------------------------
    // Credential helpers — stored as virtual attributes in the `data` column.
    //
    // stancl/tenancy persists any attribute that is NOT a custom column into the
    // `data` JSON column and exposes it as a top-level virtual attribute. So we
    // set/read `daraja` directly — `data->daraja` arrow syntax does NOT work with
    // the virtual-column model.
    // -------------------------------------------------------------------------

    public function setDarajaCredentials(array $credentials): void
    {
        $this->update(['daraja' => $credentials]);
    }

    public function getDarajaCredentials(): array
    {
        return $this->daraja ?? [];
    }

    /**
     * Resolve the tenant that owns a given M-Pesa shortcode (paybill/till). Used
     * by the C2B handler, which only receives a BusinessShortCode. The shortcode
     * lives inside each tenant's encrypted `daraja` blob, so we cannot query it in
     * SQL — we decrypt and compare. Fine at ISP-scale tenant counts.
     */
    public static function resolveByMpesaShortcode(string $shortcode): ?self
    {
        $shortcode = trim($shortcode);

        if ($shortcode === '') {
            return null;
        }

        return static::all()->first(
            fn (self $tenant) => (string) ($tenant->getDarajaCredentials()['shortcode'] ?? '') === $shortcode
        );
    }

    public function setMobilesyncCredentials(array $credentials): void
    {
        $this->update(['mobilesync' => $credentials]);
    }

    public function getMobilesyncCredentials(): array
    {
        return $this->mobilesync ?? [];
    }

    public function setMikrotikCredentials(array $credentials): void
    {
        $this->update(['mikrotik' => $credentials]);
    }

    public function getMikrotikCredentials(): array
    {
        return $this->mikrotik ?? [];
    }

    public function setAfricasTalkingCredentials(array $credentials): void
    {
        $this->update(['africas_talking' => $credentials]);
    }

    public function getAfricasTalkingCredentials(): array
    {
        return $this->africas_talking ?? [];
    }

    // -------------------------------------------------------------------------
    // SMS provider selection — which gateway this ISP sends through. Stored as a
    // plaintext virtual attribute (it is not a secret). See SmsProviderFactory.
    // -------------------------------------------------------------------------

    public function setSmsProvider(?string $provider): void
    {
        $this->update(['sms_provider' => $provider]);
    }

    public function getSmsProvider(): ?string
    {
        return $this->sms_provider ?? null;
    }

    // -------------------------------------------------------------------------
    // Plan helpers
    // -------------------------------------------------------------------------

    public function isOnTrial(): bool
    {
        return $this->plan === 'trial'
            && $this->trial_ends_at !== null
            && $this->trial_ends_at->isFuture();
    }

    public function hasExpiredTrial(): bool
    {
        return $this->plan === 'trial'
            && $this->trial_ends_at !== null
            && $this->trial_ends_at->isPast();
    }
}
