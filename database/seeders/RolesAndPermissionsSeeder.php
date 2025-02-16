<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        // Clear existing roles, permissions, and users
        Role::query()->delete();
        Permission::query()->delete();
        User::query()->delete();
        Customer::query()->delete();

        // Create Shield entity permissions
        $entities = [
            'customer',
            'package',
            'subscription',
            'invoice',
            'payment',
            'transaction',
            'role',
            'user',
            'report',
            'setting'
        ];

        $permissions = collect();
        foreach ($entities as $entity) {
            $permissions->push(
                Permission::create(['name' => "view_{$entity}"]),
                Permission::create(['name' => "view_any_{$entity}"]),
                Permission::create(['name' => "create_{$entity}"]),
                Permission::create(['name' => "update_{$entity}"]),
                Permission::create(['name' => "delete_{$entity}"]),
                Permission::create(['name' => "restore_{$entity}"]),
                Permission::create(['name' => "force_delete_{$entity}"])
            );
        }

        // Create roles
        $superAdminRole = Role::create(['name' => 'super-admin', 'guard_name' => 'web']);
        $adminRole = Role::create(['name' => 'admin', 'guard_name' => 'web']);
        $staffRole = Role::create(['name' => 'staff', 'guard_name' => 'web']);
        $customerRole = Role::create(['name' => 'customer', 'guard_name' => 'web']);

        // Super Admin gets all permissions
        $superAdminRole->givePermissionTo($permissions);

        // Create admin user
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
            'type' => 'staff',
        ]);
        $admin->assignRole('super-admin');

        // Create customer user
        $customerUser = User::create([
            'name' => 'Test Customer',
            'email' => 'customer@example.com',
            'password' => Hash::make('password'),
            'type' => 'customer',
        ]);
        $customerUser->assignRole('customer');

        // Create customer record
        Customer::create([
            'name' => $customerUser->name,
            'email' => $customerUser->email,
            'phone' => '254722000000',
            'address' => '123 Test Street',
            'city' => 'Test City',
            'radius_username' => 'testcustomer',
            'radius_password' => 'testpass123',
        ]);

        // Admin gets all permissions except force delete and restore
        $adminPermissions = $permissions->filter(function ($permission) {
            return !str_contains($permission->name, 'force_delete_') && 
                   !str_contains($permission->name, 'restore_');
        });
        $adminRole->givePermissionTo($adminPermissions);

        // Staff gets view and update permissions
        $staffPermissions = $permissions->filter(function ($permission) {
            return str_contains($permission->name, 'view_') || 
                   str_contains($permission->name, 'update_');
        });
        $staffRole->givePermissionTo($staffPermissions);

        // Customer gets limited permissions
        $customerPermissions = collect([
            'view_subscription',
            'view_any_subscription',
            'view_package',
            'view_any_package',
            'view_invoice',
            'view_any_invoice',
            'view_payment',
            'view_any_payment',
            'create_payment',
            'view_transaction',
            'view_any_transaction'
        ])->map(function ($permission) use ($permissions) {
            return $permissions->firstWhere('name', $permission);
        });
        $customerRole->givePermissionTo($customerPermissions);

        // Create super admin user if doesn't exist
        if (!User::where('email', 'admin@isp-billing.com')->exists()) {
            $user = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@isp-billing.com',
            'password' => bcrypt('admin123'),
            'type' => 'admin'
        ]);
            $user->assignRole('super-admin');
        }
    }
}
