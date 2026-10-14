<?php

require __DIR__.'/payment-environment.php';
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();
if (! $app->environment('local')) { throw new RuntimeException('Local lab only.'); }
$watch = ($argv[1] ?? '') === '--watch';
do {
    $exit = $kernel->call('payments:reconcile-mpesa', ['--tenant' => 'miricho', '--sandbox-only' => true]);
    echo $kernel->output();
    file_put_contents(__DIR__.'/../../storage/app/private/radius-lab/reconciliation-health.json',
        json_encode(['checked_at' => date(DATE_ATOM), 'exit_code' => $exit, 'pid' => getmypid()]));
    if ($watch) { sleep(60); }
} while ($watch);
exit($exit);
