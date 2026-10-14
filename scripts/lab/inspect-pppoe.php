<?php

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! $app->environment('local')) {
    throw new RuntimeException('Local lab only.');
}
tenancy()->initialize(App\Models\Tenant::findOrFail('miricho'));
$sessions = Illuminate\Support\Facades\DB::connection('radius')->table('radacct')
    ->where('username', \App\Services\Radius\RadiusIdentity::username('miricho-pppoe-lab'))->where('nasipaddress', '192.168.88.1')
    ->orderByDesc('radacctid')->limit(3)
    ->get(['acctsessionid', 'framedipaddress', 'acctstarttime', 'acctupdatetime',
        'acctstoptime', 'acctsessiontime', 'acctinputoctets', 'acctoutputoctets', 'acctterminatecause']);
echo json_encode(['sessions' => $sessions], JSON_PRETTY_PRINT).PHP_EOL;
