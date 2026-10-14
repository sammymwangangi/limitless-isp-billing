<?php

return [
    // Router destinations are operator-configured, never supplied by a browser.
    // The lab launcher sets these only for the dedicated portal process.
    'tenant' => env('HOTSPOT_TENANT'),
    'login_url' => env('HOTSPOT_LOGIN_URL'),
    'status_url' => env('HOTSPOT_STATUS_URL'),
];
