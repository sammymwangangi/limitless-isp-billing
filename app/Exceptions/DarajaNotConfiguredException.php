<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when a tenant attempts an M-Pesa operation without having its own
 * Daraja credentials configured. We never silently fall back to a shared
 * platform account — each ISP must transact on its own Paybill.
 */
class DarajaNotConfiguredException extends RuntimeException
{
    public static function forTenant(string $tenantId, array $missing): self
    {
        return new self(
            "Daraja credentials not configured for tenant [{$tenantId}]: missing "
            . implode(', ', $missing) . '.'
        );
    }
}
