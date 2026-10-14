<?php

// Dedicated lab listener: expose only subscriber routes, not admin or debug.
// Keep the normal desktop web server unchanged.
$host = strtolower($_SERVER['HTTP_HOST'] ?? '');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($host !== 'miricho.limitless-isp-billing.test:8080'
    || ! is_string($path)
    || ! preg_match('~\A/(?:portal(?:/|$)|tenant-assets/|portal-assets/)~', $path)) {
    http_response_code(404);
    exit('Not found');
}

require __DIR__.'/payment-environment.php';
require __DIR__.'/../../public/index.php';
