<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $administratorPermissions = Permission::where('guard_name', 'web')->get();

        foreach ([
            'super admin' => $administratorPermissions,
            'admin' => $administratorPermissions,
            'user' => ['karyawan.id card'],
            'Employee' => ['karyawan.id card'],
        ] as $name => $permissions) {
            $role = Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
            if ($role->wasRecentlyCreated) {
                $role->givePermissionTo($permissions);
            }
        }
    }
}
