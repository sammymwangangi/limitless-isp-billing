<?php

namespace App\Services\Radius;

use LogicException;
use InvalidArgumentException;

/** SQL identities are private to an ISP; customers keep their usual login. */
final class RadiusIdentity
{
    public static function tenantId(): string
    {
        if (! tenancy()->initialized || ! tenant('id')) {
            throw new LogicException('RADIUS operations require an ISP context.');
        }

        return (string) tenant('id');
    }

    public static function namespaceFor(string $tenantId): string
    {
        if ($tenantId === '') {
            throw new InvalidArgumentException('An ISP is required.');
        }

        return 'isp_'.substr(hash('sha256', $tenantId), 0, 32);
    }

    public static function prefix(): string
    {
        return self::namespaceFor(self::tenantId()).':';
    }

    public static function username(string $username): string
    {
        if ($username === '' || strlen($username) > 128 || preg_match('/[\x00-\x1f\x7f]/', $username)) {
            throw new InvalidArgumentException('Invalid access username.');
        }

        // Never accept an already-prefixed value as a way to select another ISP.
        return self::prefix().$username;
    }
}
