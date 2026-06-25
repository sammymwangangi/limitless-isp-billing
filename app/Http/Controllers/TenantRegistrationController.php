<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class TenantRegistrationController extends Controller
{
    public function create()
    {
        return view('tenant-register');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'slug'     => ['required', 'string', 'max:63', 'alpha_dash', 'lowercase',
                           'unique:tenants,id'],
            'email'    => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'phone'    => ['nullable', 'string', 'max:20'],
        ]);

        // Create tenant — synchronously provisions isp_{slug} DB and runs all migrations
        $tenant = Tenant::create([
            'id'            => $validated['slug'],
            'name'          => $validated['name'],
            'slug'          => $validated['slug'],
            'plan'          => 'trial',
            'trial_ends_at' => now()->addDays(14),
            'is_active'     => true,
            'email'         => $validated['email'],
            'phone'         => $validated['phone'] ?? null,
        ]);

        // Register subdomains — current env domain + production
        $centralDomain = env('CENTRAL_DOMAIN', 'limitless.co.ke');
        $domains = [['domain' => $validated['slug'] . '.' . $centralDomain]];

        // Always register the production subdomain too, unless we're already on it
        if ($centralDomain !== 'limitless.co.ke') {
            $domains[] = ['domain' => $validated['slug'] . '.limitless.co.ke'];
        }

        $tenant->domains()->createMany($domains);

        // Switch to the tenant's DB and create their first admin user
        tenancy()->initialize($tenant);

        $user = User::create([
            'name'     => $validated['name'],
            'email'    => $validated['email'],
            'password' => Hash::make($validated['password']),
            'type'     => 'admin',
        ]);

        // Seed the core roles if they don't exist yet, then assign super-admin
        $role = Role::firstOrCreate(
            ['name' => 'super-admin', 'guard_name' => 'web']
        );
        $user->assignRole($role);

        tenancy()->end();

        $dashboardUrl = 'http://' . $validated['slug'] . '.' . $centralDomain . '/admin';

        return redirect()
            ->to($dashboardUrl)
            ->with('welcome', 'Your ISP dashboard is ready. Your 14-day trial has started.');
    }
}
