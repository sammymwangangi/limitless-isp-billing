<?php

namespace App\Models;

use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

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
        'is_active' => 'boolean',
        'data' => 'array',

        // Credentials are encrypted at rest. stancl's VirtualColumn trait detects
        // these encrypted castables and stores the ciphertext inside the `data`
        // JSON column, decrypting transparently on attribute access. Do NOT cast
        // the whole `data` column — that would break VirtualColumn's encode/decode.
        'daraja' => 'encrypted:array',
        'mobilesync' => 'encrypted:array',
        'mikrotik' => 'encrypted:array',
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

    public function setPortalSettings(array $settings): void
    {
        // portal_settings is a stancl virtual column stored inside the tenant's
        // data JSON. Applying Laravel's "array" cast to a virtual column causes
        // it to be JSON-encoded before stancl encodes the data column, resulting
        // in a JSON string inside JSON. Store the array directly instead.
        $this->update([
            'portal_settings' => $this->normalisePortalSettings($settings),
        ]);
    }

    public function getPortalSettings(): array
    {
        $settings = $this->decodePortalSettings($this->portal_settings);

        return array_replace([
            'enabled' => true,
            'theme' => 'signal',
            'language' => 'en',
            'support_phone' => $this->phone,
            'support_email' => $this->email,
            'primary_color' => $this->theme_color ?? '#2563eb',
            'background_image' => null,
            'post_purchase_redirect_url' => null,
            'terms_enabled' => false,
            'terms_content' => null,
        ], $settings);
    }

    /**
     * Recover settings written by the original implementation, which could be
     * encoded more than once by the interaction between Eloquent casts and
     * stancl's virtual data column.
     *
     * @return array<string, mixed>
     */
    private function decodePortalSettings(mixed $settings): array
    {
        for ($attempt = 0; $attempt < 3 && is_string($settings); $attempt++) {
            $decoded = json_decode($settings, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                return [];
            }

            $settings = $decoded;
        }

        return is_array($settings) ? $settings : [];
    }

    /**
     * Keep the persisted settings predictable even when they are updated
     * outside the Filament form.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function normalisePortalSettings(array $settings): array
    {
        $backgroundImage = $settings['background_image'] ?? null;

        // Some Livewire upload states use a one-item array. The portal accepts
        // one background image, so persist only its storage path.
        if (is_array($backgroundImage)) {
            $backgroundImage = array_values($backgroundImage)[0] ?? null;
        }

        $primaryColor = $settings['primary_color'] ?? '#2563eb';

        if (! is_string($primaryColor) || ! preg_match('/^#[0-9a-fA-F]{6}$/', $primaryColor)) {
            $primaryColor = '#2563eb';
        }

        return [
            'enabled' => (bool) ($settings['enabled'] ?? true),
            'theme' => in_array($settings['theme'] ?? null, ['signal', 'compact', 'banner'], true)
                ? $settings['theme']
                : 'signal',
            'language' => in_array($settings['language'] ?? null, ['en'], true)
                ? $settings['language']
                : 'en',
            'support_phone' => $settings['support_phone'] ?? null,
            'support_email' => $settings['support_email'] ?? null,
            'primary_color' => strtolower($primaryColor),
            'background_image' => is_string($backgroundImage) && $backgroundImage !== ''
                ? $backgroundImage
                : null,
            'post_purchase_redirect_url' => $settings['post_purchase_redirect_url'] ?? null,
            'terms_enabled' => (bool) ($settings['terms_enabled'] ?? false),
            'terms_content' => $settings['terms_content'] ?? null,
        ];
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
