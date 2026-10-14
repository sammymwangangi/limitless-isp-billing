<?php

use App\Events\SubscriptionActivated;
use App\Models\Customer;
use App\Models\MpesaTransaction;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

function captivePortalUrl(string $tenant, string $path = '/portal'): string
{
    $centralDomain = collect(config('tenancy.central_domains'))
        ->first(fn (string $domain): bool => $domain !== 'localhost'
            && filter_var($domain, FILTER_VALIDATE_IP) === false);

    return "http://{$tenant}.{$centralDomain}{$path}";
}

test('subscriber can select a package, initiate mpesa, and observe activation', function () {
    Event::fake([SubscriptionActivated::class]);

    Http::fake([
        '*oauth/v1/generate*' => Http::response([
            'access_token' => 'portal-token',
            'expires_in' => 3599,
        ]),
        '*stkpush*' => Http::response([
            'MerchantRequestID' => 'MR-PORTAL',
            'CheckoutRequestID' => 'ws_CO_PORTAL',
            'ResponseCode' => '0',
            'ResponseDescription' => 'Success',
        ]),
    ]);

    ['tenant' => $tenant] = $this->createTenant('portalpay');
    $tenant->setDarajaCredentials([
        'consumer_key' => 'key',
        'consumer_secret' => 'secret',
        'shortcode' => '174379',
        'passkey' => 'passkey',
        'env' => 'sandbox',
    ]);

    tenancy()->initialize($tenant);

    $package = Package::create([
        'name' => 'Evening Flex',
        'price' => 50,
        'download_speed' => 10,
        'upload_speed' => 5,
        'validity_days' => 1,
        'is_active' => true,
    ]);

    tenancy()->end();

    $this->get(captivePortalUrl('portalpay'))
        ->assertOk()
        ->assertSee('Evening Flex')
        ->assertSee('Buy')
        ->assertSee('Send M-Pesa prompt');

    $this->post(captivePortalUrl('portalpay', '/portal/checkout'), [
        'package_id' => $package->id,
        'phone' => '0712 345 678',
    ])
        ->assertRedirect(captivePortalUrl('portalpay'))
        ->assertSessionHas('portal_payment_pending');

    expect(session('portal_checkout_id'))->toBe('ws_CO_PORTAL');

    tenancy()->initialize($tenant);

    $customer = Customer::where('phone', '254712345678')->first();
    $subscription = Subscription::where('customer_id', $customer->id)->first();
    $payment = Payment::where('transaction_id', 'ws_CO_PORTAL')->first();

    expect($customer)->not->toBeNull()
        ->and($customer->radius_username)->toBe('hs712345678')
        ->and($subscription->package_id)->toBe($package->id)
        ->and($subscription->status)->toBe('pending_payment')
        ->and($payment->status)->toBe('pending');

    tenancy()->end();

    expect(
        MpesaTransaction::where('checkout_request_id', 'ws_CO_PORTAL')
            ->where('tenant_id', 'portalpay')
            ->exists()
    )->toBeTrue();

    $this->getJson(captivePortalUrl('portalpay', '/portal/payment/ws_CO_PORTAL'))
        ->assertOk()
        ->assertJson([
            'status' => 'pending',
            'package' => 'Evening Flex',
        ]);

    $this->postJson('/api/mpesa/callback', [
        'Body' => [
            'stkCallback' => [
                'MerchantRequestID' => 'MR-PORTAL',
                'CheckoutRequestID' => 'ws_CO_PORTAL',
                'ResultCode' => 0,
                'ResultDesc' => 'Success',
            ],
        ],
    ])->assertOk();

    $this->getJson(captivePortalUrl('portalpay', '/portal/payment/ws_CO_PORTAL'))
        ->assertOk()
        ->assertJson([
            'status' => 'completed',
            'message' => 'Payment received. Your package is active.',
            'package' => 'Evening Flex',
        ]);

    tenancy()->initialize($tenant);
    expect($subscription->fresh()->status)->toBe('active');
    tenancy()->end();

    Event::assertDispatched(SubscriptionActivated::class);

    $this->destroyTenant($tenant);
});

test('checkout validates selection, phone, terms, and payment availability', function () {
    Http::fake();

    ['tenant' => $tenant] = $this->createTenant('portalguard');
    $tenant->setPortalSettings([
        'enabled' => true,
        'theme' => 'signal',
        'language' => 'en',
        'terms_enabled' => true,
        'terms_content' => 'Use the network responsibly.',
    ]);

    tenancy()->initialize($tenant);
    $package = Package::create([
        'name' => 'Quick Connect',
        'price' => 20,
        'validity_days' => 1,
        'is_active' => true,
    ]);
    tenancy()->end();

    $this->from(captivePortalUrl('portalguard'))
        ->post(captivePortalUrl('portalguard', '/portal/checkout'), [
            'package_id' => $package->id,
            'phone' => 'not-a-phone',
        ])
        ->assertRedirect(captivePortalUrl('portalguard'))
        ->assertSessionHasErrors(['phone', 'terms']);

    $this->from(captivePortalUrl('portalguard'))
        ->post(captivePortalUrl('portalguard', '/portal/checkout'), [
            'package_id' => $package->id,
            'phone' => '0712345678',
            'terms' => '1',
        ])
        ->assertRedirect(captivePortalUrl('portalguard'))
        ->assertSessionHas('portal_error', 'Mobile payment is not available right now. Please contact support.');

    tenancy()->initialize($tenant);
    expect(Customer::count())->toBe(0)
        ->and(Subscription::count())->toBe(0)
        ->and(Payment::count())->toBe(0);
    tenancy()->end();

    Http::assertNothingSent();

    $this->destroyTenant($tenant);
});

test('payment status is available only to the session that started checkout', function () {
    ['tenant' => $tenant] = $this->createTenant('portalstatus');

    tenancy()->initialize($tenant);
    $customer = Customer::create([
        'name' => 'Portal Status',
        'email' => 'status@example.test',
        'phone' => '254700000001',
        'address' => 'Portal',
        'city' => 'Nairobi',
        'radius_username' => 'portal_status',
        'radius_password' => 'secret',
    ]);
    $package = Package::create([
        'name' => 'Private Plan',
        'price' => 100,
        'validity_days' => 1,
        'is_active' => true,
    ]);
    $subscription = Subscription::create([
        'customer_id' => $customer->id,
        'package_id' => $package->id,
        'status' => 'pending_payment',
        'price' => 100,
        'start_date' => now(),
        'end_date' => now()->addDay(),
        'next_billing_date' => now()->addDay(),
    ]);
    Payment::create([
        'customer_id' => $customer->id,
        'subscription_id' => $subscription->id,
        'amount' => 100,
        'payment_method' => 'mpesa',
        'transaction_id' => 'ws_CO_PRIVATE',
        'status' => 'pending',
    ]);
    tenancy()->end();

    $this->getJson(captivePortalUrl('portalstatus', '/portal/payment/ws_CO_PRIVATE'))
        ->assertNotFound();

    $this->withSession(['portal_checkout_id' => 'ws_CO_PRIVATE'])
        ->getJson(captivePortalUrl('portalstatus', '/portal/payment/ws_CO_PRIVATE'))
        ->assertOk()
        ->assertJson(['status' => 'pending']);

    $this->destroyTenant($tenant);
});
