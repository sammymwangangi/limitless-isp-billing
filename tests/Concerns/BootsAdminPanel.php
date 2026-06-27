<?php

namespace Tests\Concerns;

use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;

trait BootsAdminPanel
{
    use CreatesTenant;

    /**
     * Provision a tenant with an admin user, initialize tenancy, set the admin
     * panel as current, and authenticate the admin. Returns the tenant.
     */
    protected function bootAdminPanel(string $slug): Tenant
    {
        ['tenant' => $tenant] = $this->createTenant($slug, [
            'email'    => "admin@{$slug}.com",
            'password' => Hash::make('secret'),
            'type'     => 'admin',
        ]);

        tenancy()->initialize($tenant);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::where('email', "admin@{$slug}.com")->first());

        return $tenant;
    }
}
