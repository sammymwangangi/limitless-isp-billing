<?php

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Stancl\Tenancy\Database\Models\Domain;

uses(RefreshDatabase::class);

// Track slugs provisioned in this suite so we can drop their databases afterwards.
$provisionedSlugs = [];

afterEach(function () use (&$provisionedSlugs) {
    if (tenancy()->initialized) {
        tenancy()->end();
    }

    $prefix = config('tenancy.database.prefix', 'isp_');
    foreach ($provisionedSlugs as $slug) {
        \Illuminate\Support\Facades\DB::statement("DROP DATABASE IF EXISTS `{$prefix}{$slug}`");
    }

    $provisionedSlugs = [];
});

test('registration page loads', function () {
    $this->get('/register')->assertOk()->assertSee('Start your free trial');
});

test('valid registration creates a tenant with a domain record', function () use (&$provisionedSlugs) {
    $provisionedSlugs[] = 'acmeisp';

    $this->post('/register', [
        'name'                  => 'Acme ISP',
        'slug'                  => 'acmeisp',
        'email'                 => 'admin@acmeisp.com',
        'phone'                 => '+254700000001',
        'password'              => 'Secret1234!',
        'password_confirmation' => 'Secret1234!',
    ]);

    expect(Tenant::find('acmeisp'))->not->toBeNull()
        ->and(Domain::where('domain', 'acmeisp')->exists())->toBeTrue();
});

test('valid registration creates an admin user in the tenant database', function () use (&$provisionedSlugs) {
    $provisionedSlugs[] = 'briskisp';

    $this->post('/register', [
        'name'                  => 'Brisk ISP',
        'slug'                  => 'briskisp',
        'email'                 => 'admin@briskisp.com',
        'password'              => 'Secret1234!',
        'password_confirmation' => 'Secret1234!',
    ]);

    $tenant = Tenant::findOrFail('briskisp');
    tenancy()->initialize($tenant);

    $user = User::where('email', 'admin@briskisp.com')->first();

    expect($user)->not->toBeNull()
        ->and($user->type)->toBe('admin')
        ->and($user->hasRole('super-admin'))->toBeTrue();

    tenancy()->end();
});

test('valid registration redirects to the tenant admin panel', function () use (&$provisionedSlugs) {
    $provisionedSlugs[] = 'cloudisp';

    $response = $this->post('/register', [
        'name'                  => 'Cloud ISP',
        'slug'                  => 'cloudisp',
        'email'                 => 'admin@cloudisp.com',
        'password'              => 'Secret1234!',
        'password_confirmation' => 'Secret1234!',
    ]);

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('cloudisp.')
        ->toEndWith('/admin/getting-started');
});

test('registration rejects reserved or invalid DNS labels before provisioning', function (string $slug) {
    $this->post('/register', [
        'name' => 'ISP', 'slug' => $slug, 'email' => 'admin@example.test',
        'password' => 'Secret1234!', 'password_confirmation' => 'Secret1234!',
    ])->assertSessionHasErrors('slug');
    expect(Tenant::find($slug))->toBeNull();
})->with(['api', 'platform', '-bad', 'bad-', 'bad_name', 'Uppercase']);

test('signup uses the configured domain and preserves HTTPS', function () use (&$provisionedSlugs) {
    $provisionedSlugs[] = 'secureisp';
    config(['platform.domain' => 'billing.example', 'app.url' => 'https://billing.example']);
    $this->post('/register', [
        'name' => 'Secure ISP', 'slug' => 'secureisp', 'email' => 'admin@secureisp.test',
        'password' => 'Secret1234!', 'password_confirmation' => 'Secret1234!',
    ])->assertRedirect('https://secureisp.billing.example/admin/getting-started');
});

test('registration fails when required fields are missing', function () {
    $this->post('/register', [])
        ->assertSessionHasErrors(['name', 'slug', 'email', 'password']);
});

test('registration fails when slug is already taken', function () use (&$provisionedSlugs) {
    $provisionedSlugs[] = 'fastnet';

    // First registration
    $this->post('/register', [
        'name'                  => 'FastNet ISP',
        'slug'                  => 'fastnet',
        'email'                 => 'admin@fastnet.com',
        'password'              => 'Secret1234!',
        'password_confirmation' => 'Secret1234!',
    ]);

    // Duplicate attempt
    $this->post('/register', [
        'name'                  => 'FastNet Clone',
        'slug'                  => 'fastnet',
        'email'                 => 'other@fastnet.com',
        'password'              => 'Secret1234!',
        'password_confirmation' => 'Secret1234!',
    ])->assertSessionHasErrors(['slug']);
});

test('registration fails when password confirmation does not match', function () {
    $this->post('/register', [
        'name'                  => 'Mismatch ISP',
        'slug'                  => 'mismatchisp',
        'email'                 => 'admin@mismatch.com',
        'password'              => 'Secret1234!',
        'password_confirmation' => 'Different5678!',
    ])->assertSessionHasErrors(['password']);
});

test('registration fails when slug contains invalid characters', function () {
    $this->post('/register', [
        'name'                  => 'Bad Slug ISP',
        'slug'                  => 'bad slug!',
        'email'                 => 'admin@bad.com',
        'password'              => 'Secret1234!',
        'password_confirmation' => 'Secret1234!',
    ])->assertSessionHasErrors(['slug']);
});
