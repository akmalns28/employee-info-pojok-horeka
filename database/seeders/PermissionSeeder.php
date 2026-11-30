<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $permissions = [
            'dashboard.view',
            // User Permissions
            'user.view',
            'user.create',
            'user.edit',
            'user.delete',

            // Role Permissions
            'role.view',
            'role.create',
            'role.edit',
            'role.delete',

            // Permission Permissions
            'permission.view',
            'permission.create',
            'permission.edit',
            'permission.delete',

            // Departemen Permissions
            'departemen.view',
            'departemen.create',
            'departemen.edit',
            'departemen.delete',

            'karyawan.view',
            'karyawan.create',
            'karyawan.edit',
            'karyawan.delete',
            'karyawan.import',
            'karyawan.detail',
            'karyawan.id card',

            'posisi.view',
            'posisi.create',
            'posisi.edit',
            'posisi.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(
                ['name' => $permission, 'guard_name' => 'web'],
                ['group_name' => explode('.', $permission)[0]],
            );
        }
    }
}
