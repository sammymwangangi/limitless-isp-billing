<?php

use App\Filament\Admin\Pages\CaptivePortalSettings;
use App\Filament\Admin\Pages\PaymentMethodSettings;
use App\Filament\Admin\Pages\ProfileBranding;
use App\Filament\Admin\Pages\SmsPreferences;
use App\Filament\Admin\Widgets\BusinessOverviewWidget;
use App\Filament\Admin\Widgets\OnboardingChecklistWidget;
use App\Filament\Admin\Widgets\OverdueInvoicesWidget;
use App\Models\Customer;
use App\Models\Package;
use App\Services\Sms\SmsProviderFactory;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ViewErrorBag;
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
    Livewire::test(CaptivePortalSettings::class)->assertOk();
    Livewire::test(PaymentMethodSettings::class)->assertOk();
    Livewire::test(SmsPreferences::class)->assertOk();

    $this->destroyTenant($tenant);
});

test('branding logo persists and renders across admin and portal', function () {
    Storage::fake('public');

    $tenant = $this->bootAdminPanel('setbranding');
    $logo = UploadedFile::fake()->create('isp-logo.png', 128, 'image/png');

    Livewire::test(ProfileBranding::class)
        ->fillForm([
            'name' => 'Set Branding ISP',
            'email' => 'support@setbranding.test',
            'phone' => '+254700111222',
            'theme_color' => '#0f766e',
            'logo' => $logo,
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertFormSet([
            'name' => 'Set Branding ISP',
            'theme_color' => '#0f766e',
        ]);

    $tenant = $tenant->fresh();

    expect($tenant->logo)->toBeString()
        ->and($tenant->logo)->toStartWith('branding/setbranding/')
        ->and($tenant->name)->toBe('Set Branding ISP');

    Storage::disk('public')->assertExists($tenant->logo);

    $logoUrl = Storage::disk('public')->url($tenant->logo);
    expect($logoUrl)->toStartWith('/tenant-assets/');

    Livewire::test(ProfileBranding::class)
        ->assertFormSet([
            'name' => 'Set Branding ISP',
            'logo' => $tenant->logo,
            'theme_color' => '#0f766e',
        ]);

    expect(Filament::getPanel('admin')->getBrandName())->toBe('Set Branding ISP')
        ->and(Filament::getPanel('admin')->getBrandLogo())->toBe($logoUrl);

    $portalHtml = view('portal.show', [
        'tenant' => $tenant,
        'settings' => $tenant->getPortalSettings(),
        'packages' => collect(),
        'errors' => new ViewErrorBag,
        'mobilePaymentsConfigured' => false,
    ])->render();

    expect($portalHtml)->toContain('src="'.$logoUrl.'"')
        ->and($portalHtml)->toContain('alt="Set Branding ISP logo"');

    tenancy()->end();

    $centralDomain = collect(config('tenancy.central_domains'))
        ->first(fn (string $domain): bool => $domain !== 'localhost'
            && filter_var($domain, FILTER_VALIDATE_IP) === false);

    $this->get("http://setbranding.{$centralDomain}{$logoUrl}")
        ->assertOk()
        ->assertHeader('content-type', 'image/png');

    tenancy()->initialize($tenant);

    Livewire::test(ProfileBranding::class)
        ->fillForm(['logo' => null])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertFormSet(['logo' => null]);

    Storage::disk('public')->assertMissing($tenant->logo);
    expect($tenant->fresh()->logo)->toBeNull();

    $this->destroyTenant($tenant);
});

test('captive portal appearance persists across save and reload', function () {
    Storage::fake('public');

    $tenant = $this->bootAdminPanel('setportal');
    $background = UploadedFile::fake()->create('network-background.webp', 256, 'image/webp');

    Livewire::test(CaptivePortalSettings::class)
        ->fillForm([
            'enabled' => true,
            'theme' => 'banner',
            'language' => 'en',
            'support_phone' => '+254700000000',
            'support_email' => 'support@example.test',
            'primary_color' => '#7c3aed',
            'background_image' => $background,
            'terms_enabled' => false,
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertFormSet([
            'theme' => 'banner',
            'primary_color' => '#7c3aed',
        ]);

    $tenant = $tenant->fresh();
    $settings = $tenant->getPortalSettings();

    expect($settings['primary_color'])->toBe('#7c3aed')
        ->and($settings['theme'])->toBe('banner')
        ->and($settings['background_image'])->toBeString()
        ->and($settings['background_image'])->toStartWith('portal/setportal/');

    Storage::disk('public')->assertExists($settings['background_image']);

    $backgroundUrl = Storage::disk('public')->url($settings['background_image']);
    expect($backgroundUrl)->toStartWith('/tenant-assets/');
    expect($backgroundUrl)->not->toContain('://');

    $rawData = json_decode($tenant->getRawOriginal('data'), true, flags: JSON_THROW_ON_ERROR);
    expect($rawData['portal_settings'])->toBeArray()
        ->and($rawData['portal_settings']['primary_color'])->toBe('#7c3aed');

    Livewire::test(CaptivePortalSettings::class)
        ->assertFormSet([
            'theme' => 'banner',
            'primary_color' => '#7c3aed',
            'background_image' => $settings['background_image'],
        ]);

    $portalHtml = view('portal.show', [
        'tenant' => $tenant,
        'settings' => $settings,
        'packages' => collect(),
        'errors' => new ViewErrorBag,
    ])->render();

    expect($portalHtml)->toContain('--brand: #7c3aed')
        ->and($portalHtml)->toContain('class="theme-banner"')
        ->and($portalHtml)->toContain($backgroundUrl);

    tenancy()->end();

    $centralDomain = collect(config('tenancy.central_domains'))
        ->first(fn (string $domain): bool => $domain !== 'localhost'
            && filter_var($domain, FILTER_VALIDATE_IP) === false);

    $this->get("http://setportal.{$centralDomain}{$backgroundUrl}")
        ->assertOk()
        ->assertHeader('content-type', 'image/webp')
        ->assertHeader('x-content-type-options', 'nosniff');

    $this->get("http://setportal.{$centralDomain}/tenant-assets/portal/another-tenant/private.webp")
        ->assertNotFound();

    tenancy()->initialize($tenant);

    Livewire::test(CaptivePortalSettings::class)
        ->fillForm(['background_image' => null])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertFormSet(['background_image' => null]);

    Storage::disk('public')->assertMissing($settings['background_image']);
    expect($tenant->fresh()->getPortalSettings()['background_image'])->toBeNull();

    $this->destroyTenant($tenant);
});

test('captive portal recovers legacy double encoded settings', function () {
    $tenant = $this->bootAdminPanel('setlegacyportal');

    $legacySettings = [
        'primary_color' => '#0f766e',
        'background_image' => 'portal/legacy/background.jpg',
        'theme' => 'compact',
    ];

    $tenant->forceFill([
        'portal_settings' => json_encode(json_encode($legacySettings, JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR),
    ])->save();

    $settings = $tenant->fresh()->getPortalSettings();

    expect($settings['primary_color'])->toBe('#0f766e')
        ->and($settings['background_image'])->toBe('portal/legacy/background.jpg')
        ->and($settings['theme'])->toBe('compact');

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// Payment settings save (secrets stored encrypted, not echoed)
// ---------------------------------------------------------------------------

test('payment settings save stores Daraja credentials', function () {
    $tenant = $this->bootAdminPanel('setpaysave');

    Livewire::test(PaymentMethodSettings::class)
        ->fillForm([
            'shortcode' => '174379',
            'env' => 'sandbox',
            'consumer_key' => 'CK',
            'consumer_secret' => 'CS',
            'passkey' => 'PK',
        ])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertFormSet([
            'shortcode' => '174379',
            'env' => 'sandbox',
            'consumer_key' => null,
            'consumer_secret' => null,
            'passkey' => null,
        ]);

    $creds = $tenant->fresh()->getDarajaCredentials();
    expect($creds['shortcode'])->toBe('174379')
        ->and($creds['consumer_key'])->toBe('CK')
        ->and($creds['passkey'])->toBe('PK');

    Livewire::test(PaymentMethodSettings::class)
        ->assertFormSet([
            'shortcode' => '174379',
            'env' => 'sandbox',
            'consumer_key' => null,
            'consumer_secret' => null,
            'passkey' => null,
        ]);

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

    $fingerprint = strtoupper(substr(hash('sha256', 'OLD_CK'), 0, 8));

    Livewire::test(PaymentMethodSettings::class)
        ->assertSee("fingerprint {$fingerprint}")
        ->assertDontSee('OLD_CK')
        ->assertSee('Leave blank to keep the saved value');

    $this->destroyTenant($tenant);
});

// ---------------------------------------------------------------------------
// SMS settings save
// ---------------------------------------------------------------------------

test('sms settings save stores the provider and credentials', function () {
    $tenant = $this->bootAdminPanel('setsmssave');

    Livewire::test(SmsPreferences::class)
        ->fillForm([
            'provider' => SmsProviderFactory::AFRICAS_TALKING,
            'at_username' => 'acmeisp',
            'at_sender_id' => 'ACME',
            'at_api_key' => 'AT_KEY',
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
        ->assertSee('Set up SMS (optional)')
        ->assertSee('Register your MikroTik')
        ->assertSee('Open setup and testing guide');

    Livewire::test(BusinessOverviewWidget::class)
        ->assertOk()
        ->assertSee('Revenue Today');

    Livewire::test(OverdueInvoicesWidget::class)->assertOk();

    $this->destroyTenant($tenant);
});

test('the onboarding guide stays visible after settings are saved', function () {
    $tenant = $this->bootAdminPanel('setonbdone');

    // Complete every step.
    $tenant->update(['logo' => 'branding/logo.png']);
    $tenant->setSmsProvider(SmsProviderFactory::MOBILESYNC);
    $tenant->setMobilesyncCredentials(['api_key' => 'K', 'sender_id' => 'S', 'client_id' => 'C']);
    $tenant->setDarajaCredentials(['consumer_key' => 'K', 'consumer_secret' => 'S', 'shortcode' => '1', 'passkey' => 'P']);
    Package::create(['name' => 'P', 'price' => 100, 'validity_days' => 30]);
    Customer::create(['name' => 'C', 'email' => 'c@x.com', 'address' => 'A', 'city' => 'N', 'radius_username' => 'ru', 'radius_password' => 'p']);

    expect(OnboardingChecklistWidget::canView())->toBeTrue();
    Livewire::test(\App\Filament\Admin\Pages\GettingStarted::class)
        ->assertOk()->assertSee('Start with one test customer')
        ->assertSee('Saving a router does not establish a connection')
        ->assertSee('Verify service before launch');

    $this->destroyTenant($tenant);
});
