<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class ClearPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();
        $roles = Role::all();
        foreach ($roles as $role) {
            $role->syncPermissions([]);
        }
        Permission::query()->delete();
        Role::query()->delete();
    }
}