<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Renewal reminders
    |--------------------------------------------------------------------------
    | How many days before a subscription's next_billing_date the first
    | renewal reminder SMS is sent. Reminders are sent at most once per cycle.
    */
    'reminder_days_before' => (int) env('BILLING_REMINDER_DAYS_BEFORE', 3),

    /*
    |--------------------------------------------------------------------------
    | Automatic payment (STK push)
    |--------------------------------------------------------------------------
    | When true, subscriptions that have opted into auto-renew are charged
    | automatically via M-Pesa STK push on their billing date. When false,
    | every renewal is manual: the subscription is flipped to pending_payment
    | and the customer pays through the portal. Individual subscriptions still
    | have to opt in via the `auto_renew` flag regardless of this switch.
    */
    'auto_pay_enabled' => filter_var(env('BILLING_AUTO_PAY_ENABLED', true), FILTER_VALIDATE_BOOL),

    /*
    |--------------------------------------------------------------------------
    | Currency label used in customer-facing renewal messages.
    |--------------------------------------------------------------------------
    */
    'currency' => env('BILLING_CURRENCY', 'KES'),
];
