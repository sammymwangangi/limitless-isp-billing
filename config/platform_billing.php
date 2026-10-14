<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Grace period
    |--------------------------------------------------------------------------
    | Days past a tenant invoice's due date before the tenant is suspended
    | (is_active = false, enforced by the EnsureTenantIsActive middleware).
    */
    'grace_days' => (int) env('PLATFORM_BILLING_GRACE_DAYS', 7),

    /*
    |--------------------------------------------------------------------------
    | Currency label used in platform-facing billing UI.
    |--------------------------------------------------------------------------
    */
    'currency' => env('PLATFORM_BILLING_CURRENCY', 'KES'),
];
