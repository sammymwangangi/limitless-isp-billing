<?php

use App\Models\Customer;
use App\Models\Package;
use App\Models\Router;
use App\Services\Onboarding\OnboardingChecklist;
use App\Services\Sms\SmsProviderFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

/** @return array<string,bool> keyed by step key */
function stepMap(OnboardingChecklist $checklist): array
{
    return collect($checklist->steps())->mapWithKeys(fn ($s) => [$s['key'] => $s['completed']])->all();
}

test('a brand-new tenant has nothing complete', function () {
    ['tenant' => $tenant] = $this->createTenant('onbnew');
    tenancy()->initialize($tenant);

    $checklist = new OnboardingChecklist($tenant);

    expect($checklist->completedCount())->toBe(0)
        ->and($checklist->totalCount())->toBe(5)
        ->and($checklist->isComplete())->toBeFalse()
        ->and($checklist->percentComplete())->toBe(0);

    $this->destroyTenant($tenant);
});

test('each step flips to complete as the tenant is configured', function () {
    ['tenant' => $tenant] = $this->createTenant('onbprogress');
    tenancy()->initialize($tenant);

    // Branding: logo set
    $tenant->update(['logo' => 'branding/logo.png']);
    expect(stepMap(new OnboardingChecklist($tenant))[OnboardingChecklist::STEP_BRANDING])->toBeTrue();

    // SMS configured
    $tenant->setSmsProvider(SmsProviderFactory::MOBILESYNC);
    $tenant->setMobilesyncCredentials(['api_key' => 'K', 'sender_id' => 'S', 'client_id' => 'C']);
    expect(stepMap(new OnboardingChecklist($tenant))[OnboardingChecklist::STEP_SMS])->toBeTrue();

    // Daraja configured
    $tenant->setDarajaCredentials(['consumer_key' => 'K', 'consumer_secret' => 'S', 'shortcode' => '1', 'passkey' => 'P']);
    expect(stepMap(new OnboardingChecklist($tenant))[OnboardingChecklist::STEP_PAYMENTS])->toBeTrue();

    // First plan
    Package::create(['name' => 'Plan', 'price' => 100, 'validity_days' => 30]);
    expect(stepMap(new OnboardingChecklist($tenant))[OnboardingChecklist::STEP_PLAN])->toBeTrue();

    // First subscriber
    Customer::create([
        'name' => 'C', 'email' => 'c@onb.com', 'address' => 'A', 'city' => 'N',
        'radius_username' => 'ru', 'radius_password' => 'p',
    ]);
    expect(stepMap(new OnboardingChecklist($tenant))[OnboardingChecklist::STEP_SUBSCRIBER])->toBeTrue();

    // Saved payment credentials and customers cannot hide a missing router.
    expect((new OnboardingChecklist($tenant))->isComplete())->toBeFalse();
    Router::create(['name' => 'Lab', 'ip_address' => '192.0.2.1', 'nas_identifier' => 'lab',
        'type' => 'pppoe', 'api_username' => 'test', 'api_password' => 'test']);
    expect((new OnboardingChecklist($tenant))->isComplete())->toBeTrue();
    // Optional SMS does not prevent required setup completion.
    $tenant->setSmsProvider(null);
    expect((new OnboardingChecklist($tenant))->isComplete())->toBeTrue();

    $this->destroyTenant($tenant);
});

test('partial SMS credentials do not mark the SMS step complete', function () {
    ['tenant' => $tenant] = $this->createTenant('onbsmspartial');
    tenancy()->initialize($tenant);

    $tenant->setSmsProvider(SmsProviderFactory::AFRICAS_TALKING);
    $tenant->setAfricasTalkingCredentials(['username' => 'acme']); // missing api_key, sender_id

    expect(stepMap(new OnboardingChecklist($tenant))[OnboardingChecklist::STEP_SMS])->toBeFalse();

    $this->destroyTenant($tenant);
});
