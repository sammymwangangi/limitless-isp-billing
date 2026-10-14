<?php

use App\Models\Tenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Bus;

require __DIR__.'/payment-environment.php';
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('local')) {
    throw new RuntimeException('This probe is for the local lab only.');
}
$probeId = bin2hex(random_bytes(8));
tenancy()->initialize(Tenant::findOrFail('miricho'));
$job = CallQueuedClosure::create(function () use ($probeId) {
    file_put_contents(base_path('storage/app/private/radius-lab/queue-probe-result.json'), json_encode([
        'probe' => $probeId, 'tenant' => tenant('id'), 'completed_at' => now()->toIso8601String(),
    ]));
})->onConnection('database')->onQueue('limitless-sandbox');
Bus::dispatch($job);
tenancy()->end();
echo json_encode(['queued_probe' => $probeId]).PHP_EOL;
