<?php

use App\Events\SubscriptionActivated;
use App\Listeners\HandleSubscriptionActivation;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Subscription;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

test('the activation listener is a queued (ShouldQueue) listener', function () {
    expect(new HandleSubscriptionActivation(app(App\Services\SmsService::class)))
        ->toBeInstanceOf(ShouldQueue::class);
});

test('activating a subscription queues provisioning instead of running it inline', function () {
    Queue::fake();

    ['tenant' => $tenant] = $this->createTenant('queuedactivate');
    tenancy()->initialize($tenant);

    $customer = Customer::create([
        'name'            => 'Queue Cust',
        'email'           => 'queue@example.com',
        'phone'           => '254700111222',
        'address'         => 'Addr',
        'city'            => 'Nairobi',
        'radius_username' => 'queue.user',
        'radius_password' => 'secret',
        'is_active'       => true,
    ]);
    $package = Package::create(['name' => 'Q', 'price' => 100, 'validity_days' => 30]);
    $subscription = Subscription::create([
        'customer_id'       => $customer->id,
        'package_id'        => $package->id,
        'status'            => 'active',
        'price'             => 100,
        'start_date'        => now(),
        'end_date'          => now()->addDays(30),
        'next_billing_date' => now()->addDays(30),
    ]);

    event(new SubscriptionActivated($subscription));

    // The provisioning work was pushed to the queue, not executed synchronously.
    Queue::assertPushed(CallQueuedListener::class, function ($job) {
        return $job->class === HandleSubscriptionActivation::class;
    });

    $this->destroyTenant($tenant);
});
