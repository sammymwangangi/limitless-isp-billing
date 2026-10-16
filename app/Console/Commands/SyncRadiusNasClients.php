<?php

namespace App\Console\Commands;

use App\Models\RouterConnection;
use App\Services\Radius\RadiusIdentity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Mirror operator-approved router connections into the FreeRADIUS `nas` table.
 * The client shortname is the ISP namespace, which FreeRADIUS prefixes onto every
 * User-Name (see docker/freeradius) so a router can only reach its own ISP's users.
 * FreeRADIUS reads clients at startup: restart it after syncing.
 */
class SyncRadiusNasClients extends Command
{
    protected $signature = 'radius:sync-nas';
    protected $description = 'Sync approved router connections into the FreeRADIUS nas table (platform operator only)';

    public function handle(): int
    {
        if (tenancy()->initialized) {
            $this->error('Run this command from the central platform context.');
            return self::FAILURE;
        }

        $db = DB::connection('radius');
        $active = RouterConnection::whereNull('revoked_at')->get();
        $managed = $active->pluck('source_ip')->all();

        $db->transaction(function () use ($db, $active, $managed) {
            foreach ($active as $connection) {
                $db->table('nas')->updateOrInsert(
                    ['nasname' => $connection->source_ip],
                    [
                        'shortname' => RadiusIdentity::namespaceFor($connection->tenant_id),
                        'type' => 'other',
                        'secret' => $connection->radius_secret,
                        'description' => 'router:'.$connection->router_uuid,
                    ],
                );
            }

            // Drop clients we previously synced whose connection was revoked or deleted.
            $db->table('nas')->where('description', 'like', 'router:%')
                ->whereNotIn('nasname', $managed)->delete();
        });

        $this->info("Synced {$active->count()} NAS client(s). Restart FreeRADIUS to load them.");

        return self::SUCCESS;
    }
}
