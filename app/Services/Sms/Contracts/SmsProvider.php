<?php

namespace App\Services\Sms\Contracts;

/**
 * A tenant-scoped SMS gateway. Each implementation is constructed with one
 * tenant's own credentials and Sender ID — there is no global fallback.
 */
interface SmsProvider
{
    /**
     * Send a single message. Returns true if the gateway accepted it.
     */
    public function send(string $to, string $message): bool;

    /**
     * Send the same message to many recipients.
     *
     * @param  string[]  $recipients
     * @return array{success: int, failed: int}
     */
    public function sendBulk(array $recipients, string $message): array;
}
