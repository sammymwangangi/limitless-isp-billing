<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 2 — encryption at rest.
 *
 * The `daraja`, `mobilesync` and `mikrotik` virtual attributes are now cast as
 * `encrypted:array`. Any rows written before this change hold those values as
 * PLAINTEXT arrays inside the `data` column, which would crash on read (stancl's
 * VirtualColumn passes the value to valueEncrypted(string)).
 *
 * Per product decision these are disposable sandbox credentials, so we discard
 * them. We surgically remove ONLY the credential keys — NOT the whole `data`
 * column — because `data` also stores stancl system attributes such as
 * `tenancy_db_name` that are required to resolve each tenant's database.
 *
 * Credentials are re-entered afterwards through the (now-encrypting) setters.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('tenancy.database.central_connection');
    }

    public function up(): void
    {
        $connection = $this->getConnection();

        DB::connection($connection)->table('tenants')
            ->whereNotNull('data')
            ->orderBy('id')
            ->each(function ($row) use ($connection) {
                $data = json_decode($row->data, true) ?: [];

                unset($data['daraja'], $data['mobilesync'], $data['mikrotik']);

                DB::connection($connection)->table('tenants')
                    ->where('id', $row->id)
                    ->update(['data' => json_encode($data)]);
            });
    }

    public function down(): void
    {
        // Irreversible: wiped credentials cannot be restored.
    }
};
