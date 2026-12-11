<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    public const EMPLOYEE_PERMISSIONS = [
        'user.profile',
        'karyawan.id card',
    ];

    public const OPERATIONAL_PERMISSIONS = [
        'dashboard.view',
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
        'posisi.view',
        'posisi.create',
        'posisi.edit',
        'posisi.delete',
    ];

    private const ACCESS_MANAGEMENT_PERMISSIONS = [
        'user.view',
        'user.create',
        'user.edit',
        'user.delete',
        'role.view',
        'role.create',
        'role.edit',
        'role.delete',
        'permission.view',
        'permission.create',
        'permission.edit',
        'permission.delete',
        'permissions.view',
        'permissions.create',
        'permissions.edit',
        'permissions.delete',
    ];

    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();
        $permissions = [
            ...self::EMPLOYEE_PERMISSIONS,
            ...self::OPERATIONAL_PERMISSIONS,
            ...self::ACCESS_MANAGEMENT_PERMISSIONS,
        ];

        try {
            foreach ($permissions as $permission) {
                Permission::firstOrCreate(
                    ['name' => $permission, 'guard_name' => 'web'],
                    ['group_name' => Str::before($permission, '.')],
                );
            }
        } finally {
            $registrar->forgetCachedPermissions();
        }
    }
}
