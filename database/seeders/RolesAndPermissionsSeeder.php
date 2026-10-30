<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Artisan::call('permission:cache-reset');

        $permissionModels = collect(Permissions::ALL)->map(function ($name) {
            return Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // admin: everything
        $admin = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin->syncPermissions($permissionModels);

        // manager: everything except managing users
        $manager = Role::firstOrCreate(['name' => 'manager', 'guard_name' => 'web']);
        $manager->syncPermissions($permissionModels->reject(fn ($p) => $p->name === 'manage users'));

        // staff: access the panel + manage the catalog only
        $staff = Role::firstOrCreate(['name' => 'staff', 'guard_name' => 'web']);
        $staff->syncPermissions($permissionModels->filter(fn ($p) => in_array($p->name, ['access admin', 'manage products'])));

        // Backfill: existing admins (is_admin) become full admins.
        User::where('is_admin', true)->get()->each(function (User $user) use ($admin) {
            if (! $user->hasRole($admin)) {
                $user->assignRole($admin);
            }
        });

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        Artisan::call('permission:cache-reset');
    }
}
