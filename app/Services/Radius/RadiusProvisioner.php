<?php

namespace App\Services\Radius;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Minimal, connection-agnostic writer for the FreeRADIUS `radcheck`/`radreply`
 * tables. Unlike RadiusService (whose constructor runs MySQL-specific `SHOW
 * TABLES`), this degrades gracefully when RADIUS is unreachable — so seeders and
 * tests run without a RADIUS server, and it works against a sqlite test DB.
 */
class RadiusProvisioner
{
    protected ?ConnectionInterface $db = null;

    public function __construct()
    {
        try {
            $connection = DB::connection('radius');
            $connection->getPdo(); // force a real connection
            $this->db = $connection;
        } catch (\Throwable $e) {
            Log::warning('RADIUS provisioner unavailable: ' . $e->getMessage());
            $this->db = null;
        }
    }

    public function available(): bool
    {
        return $this->db !== null;
    }

    /**
     * Create/update a RADIUS user with a cleartext password and reply attributes.
     *
     * @param  array<string, string|int>  $reply  attribute => value
     */
    public function setUser(string $username, string $password, array $reply = []): bool
    {
        $username = RadiusIdentity::username($username);
        if (! $this->db) {
            return false;
        }

        $this->db->table('radcheck')->updateOrInsert(
            ['username' => $username, 'attribute' => 'Cleartext-Password'],
            ['op' => ':=', 'value' => $password],
        );

        foreach ($reply as $attribute => $value) {
            $this->db->table('radreply')->updateOrInsert(
                ['username' => $username, 'attribute' => $attribute],
                ['op' => ':=', 'value' => (string) $value],
            );
        }

        return true;
    }

    /** Remove a RADIUS user entirely (both check and reply rows). */
    public function removeUser(string $username): bool
    {
        $username = RadiusIdentity::username($username);
        if (! $this->db) {
            return false;
        }

        $this->db->table('radcheck')->where('username', $username)->delete();
        $this->db->table('radreply')->where('username', $username)->delete();

        return true;
    }
}
