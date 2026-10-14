<?php

namespace App\Services\Onboarding;

use App\Models\Customer;
use App\Models\Package;
use App\Models\Router;
use App\Models\Tenant;
use App\Services\Sms\SmsProviderFactory;

/**
 * Derives a tenant's activation checklist from real state. Each step reports
 * whether it is complete; the dashboard widget maps step keys to deep links.
 *
 * Must run inside the tenant context (plan/subscriber checks hit the tenant DB).
 */
class OnboardingChecklist
{
    public const STEP_BRANDING = 'branding';
    public const STEP_SMS = 'sms';
    public const STEP_PAYMENTS = 'payments';
    public const STEP_PLAN = 'plan';
    public const STEP_SUBSCRIBER = 'subscriber';
    public const STEP_ROUTER = 'router';

    public function __construct(protected Tenant $tenant) {}

    public static function forCurrentTenant(): self
    {
        $tenant = tenant();

        if (! $tenant instanceof Tenant) {
            throw new \RuntimeException('OnboardingChecklist requires an active tenant context.');
        }

        return new self($tenant);
    }

    /**
     * @return array<int, array{key: string, label: string, description: string, completed: bool, required: bool}>
     */
    public function steps(): array
    {
        return [
            $this->step(self::STEP_BRANDING, 'Set your name & logo', 'Add your ISP name and upload a logo.', $this->brandingComplete()),
            $this->step(self::STEP_ROUTER, 'Register your MikroTik', 'Add the router that will provide your customers with internet. Registration is followed by a connection test.', Router::query()->exists()),
            $this->step(self::STEP_PAYMENTS, 'Set up subscriber payments', 'Save your M-Pesa credentials, then complete a test payment to check that access activates.', $this->darajaComplete()),
            $this->step(self::STEP_PLAN, 'Create your first plan', 'Define a package your subscribers can buy.', $this->planComplete()),
            $this->step(self::STEP_SUBSCRIBER, 'Add your first subscriber', 'Onboard a customer to start billing.', $this->subscriberComplete()),
            $this->step(self::STEP_SMS, 'Set up SMS (optional)', 'Send payment and expiry notifications to your customers.', $this->smsComplete(), false),
        ];
    }

    public function completedCount(): int
    {
        return count(array_filter($this->steps(), fn ($step) => $step['required'] && $step['completed']));
    }

    public function totalCount(): int
    {
        return count(array_filter($this->steps(), fn ($step) => $step['required']));
    }

    public function isComplete(): bool
    {
        return $this->completedCount() === $this->totalCount();
    }

    public function percentComplete(): int
    {
        return (int) round(($this->completedCount() / $this->totalCount()) * 100);
    }

    // -------------------------------------------------------------------------
    // Per-step state
    // -------------------------------------------------------------------------

    protected function brandingComplete(): bool
    {
        return ! empty($this->tenant->name) && ! empty($this->tenant->logo);
    }

    protected function smsComplete(): bool
    {
        return app(SmsProviderFactory::class)->isConfiguredFor($this->tenant);
    }

    protected function darajaComplete(): bool
    {
        $creds = $this->tenant->getDarajaCredentials();

        foreach (['consumer_key', 'consumer_secret', 'shortcode', 'passkey'] as $key) {
            if (empty($creds[$key] ?? null)) {
                return false;
            }
        }

        return true;
    }

    protected function planComplete(): bool
    {
        return Package::query()->where('is_active', true)->exists();
    }

    protected function subscriberComplete(): bool
    {
        return Customer::query()->where('is_active', true)->exists();
    }

    /**
     * @return array{key: string, label: string, description: string, completed: bool, required: bool}
     */
    protected function step(string $key, string $label, string $description, bool $completed, bool $required = true): array
    {
        return compact('key', 'label', 'description', 'completed', 'required');
    }
}
