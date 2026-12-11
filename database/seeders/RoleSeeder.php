<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        try {
            DB::transaction(function () {
                Role::findOrCreate('super admin', 'web')
                    ->syncPermissions(Permission::where('guard_name', 'web')->get());
                Role::findOrCreate('admin', 'web')->syncPermissions([
                    ...PermissionSeeder::OPERATIONAL_PERMISSIONS,
                    ...PermissionSeeder::EMPLOYEE_PERMISSIONS,
                ]);
                Role::findOrCreate('employee', 'web')->syncPermissions(PermissionSeeder::EMPLOYEE_PERMISSIONS);
            });
        } finally {
            $registrar->forgetCachedPermissions();
        }
    }
}
