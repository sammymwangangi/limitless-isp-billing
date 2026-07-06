<?php

use App\Models\Customer;
use App\Models\Package;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Concerns\CreatesTenant;

uses(RefreshDatabase::class, CreatesTenant::class);

afterEach(function () {
    if (tenancy()->initialized) {
        tenancy()->end();
    }
});

test('model changes are recorded in the tenant activity log', function () {
    ['tenant' => $tenant] = $this->createTenant('audittenant');
    tenancy()->initialize($tenant);

    $package = Package::create([
        'name'          => 'Audited Pkg',
        'price'         => 1000,
        'validity_days' => 30,
    ]);

    // created + updated events are captured...
    $package->update(['price' => 1500]);

    $activities = Activity::all();

    expect($activities->where('description', 'created')->count())->toBeGreaterThanOrEqual(1)
        ->and($activities->where('description', 'updated')->count())->toBeGreaterThanOrEqual(1);

    // ...and the update records the dirty change (stored in attribute_changes).
    $updated = Activity::where('description', 'updated')->latest('id')->first();
    expect(data_get($updated->attribute_changes->toArray(), 'attributes.price'))->toBe('1500.00')
        ->and(data_get($updated->attribute_changes->toArray(), 'old.price'))->toBe('1000.00');

    $this->destroyTenant($tenant);
});

test('sensitive customer fields are never written to the audit log', function () {
    ['tenant' => $tenant] = $this->createTenant('auditsecret');
    tenancy()->initialize($tenant);

    Customer::create([
        'name'            => 'Secret Cust',
        'email'           => 'secret@example.com',
        'phone'           => '254700111222',
        'address'         => 'Addr',
        'city'            => 'Nairobi',
        'radius_username' => 'secret.user',
        'radius_password' => 'SUPERSECRET',
        'is_active'       => true,
    ]);

    $logged = Activity::all()->pluck('properties')->map->toArray();

    expect(collect($logged)->toJson())->not->toContain('SUPERSECRET')
        ->and(collect($logged)->toJson())->not->toContain('radius_password');

    $this->destroyTenant($tenant);
});
