<?php

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->environment('local')) { throw new RuntimeException('Local lab only.'); }
$path = base_path('storage/app/private/radius-lab/isolation-probe.json');
$db = Illuminate\Support\Facades\DB::connection('radius');
if (($argv[1] ?? '') === 'cleanup') {
    $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $rows = $db->table('radacct')->where('acctsessionid', $data['session'])->get(['username', 'nasipaddress', 'acctstoptime']);
    if (count($rows) !== 1 || $rows[0]->username !== $data['namespace_b'].':'.$data['username'] || $rows[0]->nasipaddress !== '127.0.0.2' || ! $rows[0]->acctstoptime) {
        throw new RuntimeException('Accounting isolation assertion failed.');
    }
    foreach (['radcheck', 'radreply', 'radpostauth', 'radacct'] as $table) {
        $db->table($table)->whereIn('username', [$data['namespace_a'].':'.$data['username'], $data['namespace_b'].':'.$data['username']])->delete();
    }
    echo "PASS: accounting uses ISP B's namespace and authenticated source despite claimed MikroTik NAS address. Probe rows removed.\n";
    exit;
}
$data = [
    'namespace_a' => App\Services\Radius\RadiusIdentity::namespaceFor('miricho'),
    'namespace_b' => App\Services\Radius\RadiusIdentity::namespaceFor('temporary-isolation-probe'),
    'username' => 'isolation-'.bin2hex(random_bytes(6)),
    'password_a' => bin2hex(random_bytes(16)), 'password_b' => bin2hex(random_bytes(16)),
    'secret_b' => bin2hex(random_bytes(32)), 'session' => 'isolation-'.bin2hex(random_bytes(8)),
];
foreach (['a', 'b'] as $suffix) {
    $db->table('radcheck')->insert(['username' => $data['namespace_'.$suffix].':'.$data['username'], 'attribute' => 'Cleartext-Password', 'op' => ':=', 'value' => $data['password_'.$suffix]]);
}
file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo "Two independent ISP credentials prepared for one shared login.\n";
