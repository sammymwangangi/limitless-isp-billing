<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a tenant attempts to send SMS without a usable provider
 * configuration. We never fall back to a shared gateway or global Sender ID —
 * each ISP sends on its own account.
 */
class SmsNotConfiguredException extends RuntimeException
{
    public static function noProvider(string $tenantId): self
    {
        return new self("No SMS provider configured for tenant [{$tenantId}].");
    }

    public static function missingCredentials(string $tenantId, string $provider, array $missing): self
    {
        return new self(
            "SMS provider [{$provider}] is not fully configured for tenant [{$tenantId}]: missing "
            . implode(', ', $missing) . '.'
        );
    }

    public static function noTenant(): self
    {
        return new self('SMS requires an active tenant context; none was initialized.');
    }
}
