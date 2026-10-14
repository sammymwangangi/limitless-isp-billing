<?php

// Shared only by the dedicated lab processes, not the desktop app.
putenv('QUEUE_CONNECTION=database');
putenv('DB_QUEUE_CONNECTION=mysql');
putenv('DB_QUEUE=limitless-sandbox');
putenv('APP_DEBUG=false');
$labRuntimePath = __DIR__.'/../../storage/app/private/radius-lab/payment-runtime.json';
if (is_file($labRuntimePath)) {
    $labRuntime = json_decode(file_get_contents($labRuntimePath), true, flags: JSON_THROW_ON_ERROR);
    if (! empty($labRuntime['callback_url'])) {
        putenv('MPESA_CALLBACK_URL='.$labRuntime['callback_url']);
    }
}
