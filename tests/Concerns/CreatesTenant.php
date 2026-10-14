<?php

namespace Tests\Concerns;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

trait CreatesTenant
{
    /**
     * Provision a tenant and optionally create an admin user inside it.
     * Returns ['tenant' => Tenant, 'user' => User|null].
     */
    protected function createTenant(string $slug, array $userAttributes = []): array
    {
        // Defensively clean up any leftover from a previous interrupted test run.
        $prefix = config('tenancy.database.prefix', 'isp_');
        DB::statement("DROP DATABASE IF EXISTS `{$prefix}{$slug}`");
        Tenant::find($slug)?->delete();

        $tenant = Tenant::create([
            'id'            => $slug,
            'name'          => ucfirst($slug) . ' ISP',
            'slug'          => $slug,
            'plan'          => 'trial',
            'trial_ends_at' => now()->addDays(14),
            'is_active'     => true,
            'email'         => "admin@{$slug}.com",
        ]);

        $tenant->domains()->create(['domain' => $slug]);

        $user = null;

        if ($userAttributes !== []) {
            tenancy()->initialize($tenant);

            $attrs = array_merge([
                'name'     => 'Admin User',
                'email'    => "admin@{$slug}.com",
                'password' => Hash::make('password'),
                'type'     => 'admin',
            ], $userAttributes);

            $user = User::create($attrs);

            Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']);
            $user->assignRole('super-admin');

            tenancy()->end();
        }

        return compact('tenant', 'user');
    }

    /**
     * Drop the physical tenant database and remove the tenant record.
     */
    protected function destroyTenant(Tenant $tenant): void
    {
        $dbName = $tenant->database()->getName();

        if (tenancy()->initialized && tenant()?->id === $tenant->id) {
            tenancy()->end();
        }

        DB::statement("DROP DATABASE IF EXISTS `{$dbName}`");
    }
}
