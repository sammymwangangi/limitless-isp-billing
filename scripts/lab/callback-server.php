<?php

use App\Models\MpesaTransaction;
use App\Models\Tenant;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;

require __DIR__.'/payment-environment.php';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if ($path === '/health' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    header('Content-Type: application/json');
    exit('{"service":"limitless-sandbox-callback","status":"ready"}');
}
$expectedPath = '/sandbox/'.($labRuntime['callback_token'] ?? '').'/mpesa/callback';
if (empty($labRuntime['callback_token']) || ! is_string($path)
    || ! hash_equals($expectedPath, $path) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(404);
    exit('Not found');
}
$body = file_get_contents('php://input', false, null, 0, 65537);
if (strlen($body) > 65536) {
    http_response_code(413);
    exit('Payload too large');
}
$data = json_decode($body, true);
$checkout = $data['Body']['stkCallback']['CheckoutRequestID'] ?? null;
if (! is_string($checkout) || strlen($checkout) > 200) {
    http_response_code(400);
    exit('Invalid callback');
}

// Forward only this lab tenant's registered sandbox transactions. There are no
// public admin, tenant portal, filesystem or general-purpose API routes here.
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$tenant = Tenant::find('miricho');
if (! $app->environment('local') || ! $tenant
    || ($tenant->getDarajaCredentials()['env'] ?? null) !== 'sandbox'
    || ! MpesaTransaction::where('checkout_request_id', $checkout)->where('tenant_id', 'miricho')->exists()) {
    http_response_code(404);
    exit('Sandbox transaction not found');
}
$_SERVER['REQUEST_URI'] = '/api/mpesa/callback';
$_SERVER['HTTP_HOST'] = 'limitless-isp-billing.test';
$app->handleRequest(Request::capture());
