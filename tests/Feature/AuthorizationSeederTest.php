<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AuthorizationSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_only_creates_permissions_and_default_roles(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertEqualsCanonicalizing(['admin', 'employee', 'super admin'], Role::pluck('name')->all());
        $this->assertEqualsCanonicalizing(['user.profile', 'karyawan.id card'], $this->permissionsFor('employee'));
        $this->assertEqualsCanonicalizing([
            'user.profile', 'dashboard.view',
            'departemen.view', 'departemen.create', 'departemen.edit', 'departemen.delete',
            'posisi.view', 'posisi.create', 'posisi.edit', 'posisi.delete',
            'karyawan.view', 'karyawan.create', 'karyawan.edit', 'karyawan.delete',
            'karyawan.import', 'karyawan.detail', 'karyawan.id card',
        ], $this->permissionsFor('admin'));
        $this->assertEqualsCanonicalizing(
            Permission::where('guard_name', 'web')->pluck('name')->all(),
            $this->permissionsFor('super admin'),
        );
        foreach (['user.edit', 'role.edit', 'permission.view', 'permissions.view', 'permissions.edit'] as $permission) {
            $this->assertContains($permission, $this->permissionsFor('super admin'));
        }
        foreach (['users', 'karyawans', 'departemens', 'divisis', 'posisis'] as $table) {
            $this->assertDatabaseEmpty($table);
        }
    }

    public function test_reseeding_keeps_custom_records_and_user_assignments(): void
    {
        $custom = Permission::create(['name' => 'audit.review', 'guard_name' => 'web', 'group_name' => 'audit']);
        $otherGuard = Permission::create(['name' => 'audit.api', 'guard_name' => 'api', 'group_name' => 'audit']);
        $oldProfile = Permission::create(['name' => 'user.profile', 'guard_name' => 'web', 'group_name' => 'existing']);
        $roleEdit = Permission::create(['name' => 'role.edit', 'guard_name' => 'web', 'group_name' => 'role']);
        $customRole = Role::findOrCreate('auditor', 'web')->givePermissionTo($custom);
        $legacyRole = Role::findOrCreate('user', 'web')->givePermissionTo($oldProfile);
        $admin = Role::findOrCreate('admin', 'web')->givePermissionTo($roleEdit);
        $employee = Role::findOrCreate('employee', 'web')->givePermissionTo($roleEdit);
        $user = User::create([
            'slug' => 'existing-user',
            'nama_depan' => 'Existing User',
            'email' => 'existing@example.test',
            'password' => 'test-password',
        ])->assignRole([$customRole, $legacyRole, $admin])->givePermissionTo($custom);

        app(PermissionRegistrar::class)->getPermissions();
        $this->seed(DatabaseSeeder::class);
        $count = Permission::count();
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('permissions', $count);
        $this->assertDatabaseCount('roles', 5);
        $this->assertDatabaseCount('users', 1);
        $this->assertSame($oldProfile->id, Permission::findByName('user.profile', 'web')->id);
        $this->assertSame('existing', $oldProfile->fresh()->group_name);
        $this->assertModelExists($otherGuard);
        $this->assertSame(['audit.review'], $this->permissionsFor('auditor'));
        $this->assertSame(['user.profile'], $this->permissionsFor('user'));
        $this->assertEqualsCanonicalizing(['admin', 'auditor', 'user'], $user->fresh()->getRoleNames()->all());
        $this->assertTrue($user->fresh()->hasDirectPermission($custom));
        $this->assertFalse($admin->fresh()->hasPermissionTo($roleEdit));
        $this->assertFalse($employee->fresh()->hasPermissionTo($roleEdit));
        $this->assertContains('audit.review', $this->permissionsFor('super admin'));
        $this->assertNotContains('audit.api', $this->permissionsFor('super admin'));
        $this->assertSame('permissions.edit', Permission::findByName('permissions.edit', 'web')->name);
    }

    private function permissionsFor(string $role): array
    {
        return Role::findByName($role, 'web')->permissions()->pluck('name')->all();
    }
}
