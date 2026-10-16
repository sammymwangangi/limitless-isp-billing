<?php

return [
    'domain' => env('CENTRAL_DOMAIN', 'limitless.co.ke'),
    // Public address ISP routers send RADIUS to (UDP 1812/1813). Shown in the onboarding guide.
    'radius_address' => env('RADIUS_PUBLIC_ADDRESS'),
    'reserved_subdomains' => ['www', 'admin', 'api', 'app', 'platform', 'billing', 'support', 'mail', 'status', 'assets'],
];
