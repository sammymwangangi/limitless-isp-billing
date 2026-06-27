<?php

namespace App\Services;

use App\Models\SMS;
use App\Services\Sms\Contracts\SmsProvider;
use App\Services\Sms\SmsProviderFactory;

/**
 * Tenant-scoped SMS facade. Delegates to the gateway configured for the active
 * tenant (MobileSync or Africa's Talking), resolved lazily at send time so that
 * `new SmsService()` callers and container-injected callers behave identically.
 */
class SmsService
{
    protected SmsProviderFactory $factory;

    protected ?SmsProvider $provider = null;

    public function __construct(?SmsProviderFactory $factory = null)
    {
        $this->factory = $factory ?? app(SmsProviderFactory::class);
    }

    /**
     * Send SMS from a model record and update its status.
     */
    public function sendSMS(SMS $sms): bool
    {
        $success = $this->send($sms->recipient, $sms->message);

        $sms->update([
            'status'          => $success ? 'sent' : 'failed',
            'delivery_status' => $success ? 'delivered' : 'failed',
            'sent_at'         => $success ? now() : null,
            'error_message'   => $success ? null : 'SMS gateway error',
        ]);

        return $success;
    }

    /**
     * Send a single SMS message via the active tenant's gateway.
     */
    public function send(string $to, string $message): bool
    {
        return $this->provider()->send($to, $message);
    }

    /**
     * Send the same message to multiple recipients.
     *
     * @param  string[]  $recipients  Phone numbers in international format (e.g. 254XXXXXXXXX)
     * @return array{success: int, failed: int}
     */
    public function sendBulk(array $recipients, string $message): array
    {
        return $this->provider()->sendBulk($recipients, $message);
    }

    /**
     * Resolve (once) the gateway for the active tenant. Throws
     * SmsNotConfiguredException when no tenant/provider/credentials are set.
     */
    protected function provider(): SmsProvider
    {
        return $this->provider ??= $this->factory->forCurrentTenant();
    }
}
