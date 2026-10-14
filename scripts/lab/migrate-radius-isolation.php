<?php

// One-time, local lab migration. Shared deployments need an ownership-reviewed import.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->environment('local') || ($argv[1] ?? '') !== 'apply') {
    exit("Local lab only. Run with apply after reviewing the ISP ownership.\n");
}
$tenant = App\Models\Tenant::findOrFail('miricho');
tenancy()->initialize($tenant);
$db = Illuminate\Support\Facades\DB::connection('radius');
$users = App\Models\Customer::pluck('radius_username')
    ->merge(App\Models\Voucher::pluck('code'))
    ->merge(App\Models\Device::pluck('username'))
    ->merge(App\Models\MacBinding::pluck('mac_address'))->filter()->unique();
$backup = [];
foreach (['radcheck', 'radreply', 'radusergroup', 'radacct', 'radpostauth'] as $table) {
    $backup[$table] = $db->table($table)->whereIn('username', $users)->get();
}
$directory = base_path('storage/app/private/radius-lab');
file_put_contents($directory.'/isolation-backup-'.date('YmdHis').'.json', json_encode($backup, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
foreach (array_keys($backup) as $table) {
    $schema = $db->getDatabaseName();
    if (! preg_match('/^[a-zA-Z0-9_]+$/', $schema)) { throw new RuntimeException('Invalid schema.'); }
    Illuminate\Support\Facades\DB::connection(config('tenancy.database.central_connection'))
        ->statement("ALTER TABLE `$schema`.`$table` MODIFY username VARCHAR(253) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT ''");
}
$changed = 0;
$db->transaction(function () use ($db, $users, &$changed) {
    foreach ($users as $username) {
        $key = App\Services\Radius\RadiusIdentity::username($username);
        foreach (['radcheck', 'radreply', 'radusergroup'] as $table) {
            // Abort on a partial/conflicting migration rather than overwrite a new account.
            if ($db->table($table)->where('username', $key)->exists() && $db->table($table)->where('username', $username)->exists()) {
                throw new RuntimeException('Both legacy and scoped rows exist; review the private backup.');
            }
            $changed += $db->table($table)->where('username', $username)->update(['username' => $key]);
        }
        $changed += $db->table('radacct')->where('username', $username)->where('nasipaddress', '192.168.88.1')->update(['username' => $key]);
    }
});
file_put_contents($directory.'/isolation-namespace.json', json_encode([
    'tenant_id' => 'miricho', 'namespace' => App\Services\Radius\RadiusIdentity::namespaceFor('miricho'),
], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode(['owned_usernames' => $users->count(), 'migrated_rows' => $changed, 'backup_saved' => true], JSON_PRETTY_PRINT)."\n";
