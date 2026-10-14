<?php

namespace App\Services\Sms;

use App\Exceptions\SmsNotConfiguredException;
use App\Models\Tenant;
use App\Services\Sms\Contracts\SmsProvider;

/**
 * Resolves the SMS gateway for a tenant based on its configured provider and
 * that provider's own encrypted credentials. Fails loudly when unconfigured —
 * never a shared gateway or global Sender ID.
 */
class SmsProviderFactory
{
    public const MOBILESYNC = 'mobilesync';
    public const AFRICAS_TALKING = 'africas_talking';

    public function forCurrentTenant(): SmsProvider
    {
        $tenant = tenant();

        if (! $tenant instanceof Tenant) {
            throw SmsNotConfiguredException::noTenant();
        }

        return $this->forTenant($tenant);
    }

    public function forTenant(Tenant $tenant): SmsProvider
    {
        return match ($tenant->getSmsProvider()) {
            self::MOBILESYNC      => $this->makeMobileSync($tenant),
            self::AFRICAS_TALKING => $this->makeAfricasTalking($tenant),
            default               => throw SmsNotConfiguredException::noProvider($tenant->id),
        };
    }

    /**
     * Whether the tenant has a fully-configured, usable SMS gateway. Never throws.
     */
    public function isConfiguredFor(Tenant $tenant): bool
    {
        try {
            $this->forTenant($tenant);

            return true;
        } catch (SmsNotConfiguredException) {
            return false;
        }
    }

    protected function makeMobileSync(Tenant $tenant): SmsProvider
    {
        $creds = $tenant->getMobilesyncCredentials();
        $this->assertConfigured($tenant, self::MOBILESYNC, $creds, ['api_key', 'sender_id', 'client_id']);

        return new MobileSyncProvider(
            $creds['api_key'],
            $creds['sender_id'],
            $creds['client_id'],
        );
    }

    protected function makeAfricasTalking(Tenant $tenant): SmsProvider
    {
        $creds = $tenant->getAfricasTalkingCredentials();
        $this->assertConfigured($tenant, self::AFRICAS_TALKING, $creds, ['username', 'api_key', 'sender_id']);

        return new AfricasTalkingProvider(
            $creds['username'],
            $creds['api_key'],
            $creds['sender_id'],
        );
    }

    /**
     * @param  array<string, mixed>  $creds
     * @param  string[]  $required
     */
    protected function assertConfigured(Tenant $tenant, string $provider, array $creds, array $required): void
    {
        $missing = array_values(array_filter(
            $required,
            fn (string $key) => empty($creds[$key] ?? null),
        ));

        if ($missing !== []) {
            throw SmsNotConfiguredException::missingCredentials($tenant->id, $provider, $missing);
        }
    }
}
