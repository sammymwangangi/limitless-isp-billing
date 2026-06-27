<?php

use App\Filament\Admin\Pages\PaymentMethodSettings;
use App\Filament\Admin\Pages\ProfileBranding;
use App\Filament\Admin\Pages\SmsPreferences;
use App\Filament\Admin\Widgets\BusinessOverviewWidget;
use App\Filament\Admin\Widgets\OnboardingChecklistWidget;
use App\Filament\Admin\Widgets\OverdueInvoicesWidget;
use App\Models\User;
use App\Services\Sms\SmsProviderFactory;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Concerns\BootsAdminPanel;

uses(RefreshDatabase::class, BootsAdminPanel::class);

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

// ---------------------------------------------------------------------------
// Settings pages mount
// ---------------------------------------------------------------------------

test('settings pages mount for an authenticated tenant admin', function () {
    $tenant = $this->bootAdminPanel('setmount');

    Livewire::test(ProfileBranding::class)->assertOk();
    Livewire::test(PaymentMethodSettings::class)->assertOk();
    Livewire::test(SmsPreferences::class)->assertOk();

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Payment settings save (secrets stored encrypted, not echoed)
// ---------------------------------------------------------------------------

test('payment settings save stores Daraja credentials', function () {
    $tenant = $this->bootAdminPanel('setpaysave');

    Livewire::test(PaymentMethodSettings::class)
        ->fillForm([
            'shortcode'       => '174379',
            'env'             => 'sandbox',
            'consumer_key'    => 'CK',
            'consumer_secret' => 'CS',
            'passkey'         => 'PK',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $creds = $tenant->fresh()->getDarajaCredentials();
    expect($creds['shortcode'])->toBe('174379')
        ->and($creds['consumer_key'])->toBe('CK')
        ->and($creds['passkey'])->toBe('PK');

    $this->destroyTenant($tenant);
});

test('blank secret fields keep the previously stored value', function () {
    $tenant = $this->bootAdminPanel('setpaykeep');
    $tenant->setDarajaCredentials(['consumer_key' => 'OLD_CK', 'consumer_secret' => 'OLD_CS', 'shortcode' => '111', 'passkey' => 'OLD_PK']);

    // Save again changing only the shortcode, leaving secrets blank.
    Livewire::test(PaymentMethodSettings::class)
        ->fillForm(['shortcode' => '222', 'env' => 'sandbox'])
        ->call('save')
        ->assertHasNoFormErrors();

    $creds = $tenant->fresh()->getDarajaCredentials();
    expect($creds['shortcode'])->toBe('222')
        ->and($creds['consumer_key'])->toBe('OLD_CK')
        ->and($creds['passkey'])->toBe('OLD_PK');

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// SMS settings save
// ---------------------------------------------------------------------------

test('sms settings save stores the provider and credentials', function () {
    $tenant = $this->bootAdminPanel('setsmssave');

    Livewire::test(SmsPreferences::class)
        ->fillForm([
            'provider'       => SmsProviderFactory::AFRICAS_TALKING,
            'at_username'    => 'acmeisp',
            'at_sender_id'   => 'ACME',
            'at_api_key'     => 'AT_KEY',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $tenant = $tenant->fresh();
    expect($tenant->getSmsProvider())->toBe(SmsProviderFactory::AFRICAS_TALKING)
        ->and($tenant->getAfricasTalkingCredentials()['sender_id'])->toBe('ACME')
        ->and($tenant->getAfricasTalkingCredentials()['api_key'])->toBe('AT_KEY');

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Dashboard widgets render
// ---------------------------------------------------------------------------

test('dashboard widgets render in tenant context', function () {
    $tenant = $this->bootAdminPanel('setwidgets');

    Livewire::test(OnboardingChecklistWidget::class)
        ->assertOk()
        ->assertSee('Configure SMS');

    Livewire::test(BusinessOverviewWidget::class)
        ->assertOk()
        ->assertSee('Revenue Today');

    Livewire::test(OverdueInvoicesWidget::class)->assertOk();

    $this->destroyTenant($tenant);
});

test('the onboarding widget is hidden once onboarding is complete', function () {
    $tenant = $this->bootAdminPanel('setonbdone');

    // Complete every step.
    $tenant->update(['logo' => 'branding/logo.png']);
    $tenant->setSmsProvider(SmsProviderFactory::MOBILESYNC);
    $tenant->setMobilesyncCredentials(['api_key' => 'K', 'sender_id' => 'S', 'client_id' => 'C']);
    $tenant->setDarajaCredentials(['consumer_key' => 'K', 'consumer_secret' => 'S', 'shortcode' => '1', 'passkey' => 'P']);
    App\Models\Package::create(['name' => 'P', 'price' => 100, 'validity_days' => 30]);
    App\Models\Customer::create(['name' => 'C', 'email' => 'c@x.com', 'address' => 'A', 'city' => 'N', 'radius_username' => 'ru', 'radius_password' => 'p']);

    expect(OnboardingChecklistWidget::canView())->toBeFalse();

    $this->destroyTenant($tenant);
});
