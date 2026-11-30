<?php

namespace Tests\Feature;

use App\Models\Departemen;
use App\Models\Divisi;
use App\Models\Karyawan;
use App\Models\Posisi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InitialDataSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.default_admin_email' => 'administrator@example.test',
            'initial-data.path' => null,
            'initial-data.use_samples' => true,
        ]);
    }

    public function test_reseeding_sample_data_preserves_employee_and_rbac_changes(): void
    {
        $this->seed();

        $employee = Karyawan::sole();
        $this->assertSame('000001', $employee->nip);
        $this->assertSame($employee->divisi_uuid, $employee->posisi->divisi_uuid);
        $this->assertSame('IT', $employee->posisi->divisi->departemen->kode_departemen);
        $this->assertNull($employee->user_uuid);

        foreach (['administrator@example.test' => 'admin', $employee->email => 'Employee'] as $email => $role) {
            $user = User::where('email', $email)->sole();
            $this->assertTrue($user->hasRole($role));
            $this->assertSame($email, $user->keycloak_enrollment_email);
            $this->assertNull($user->keycloak_verified_at);
            $this->assertNull($user->keycloak_subject);
            $this->assertNull($user->keycloak_issuer);
        }

        $counts = [Departemen::count(), Divisi::count(), Posisi::count(), Role::count(), Permission::count()];
        $employee->update(['nama_depan' => 'Updated employee', 'status' => false]);
        $role = Role::findByName('Employee');
        $role->syncPermissions(['dashboard.view']);
        $permission = Permission::findByName('dashboard.view');
        $permission->update(['group_name' => 'custom']);

        $this->seed();

        $this->assertSame($counts, [Departemen::count(), Divisi::count(), Posisi::count(), Role::count(), Permission::count()]);
        $this->assertDatabaseCount('users', 2);
        $this->assertSame($employee->uuid, Karyawan::sole()->uuid);
        $this->assertSame('Updated employee', $employee->fresh()->nama_depan);
        $this->assertFalse($employee->fresh()->status);
        $this->assertSame(['dashboard.view'], $role->fresh()->permissions->pluck('name')->all());
        $this->assertSame('custom', $permission->fresh()->group_name);
    }

    public function test_configured_data_is_repeatable_and_takes_precedence_over_samples(): void
    {
        $data = $this->roster();
        User::create([
            'email' => 'Administrator@example.test',
            'nama_depan' => 'Existing administrator',
            'slug' => 'existing-administrator',
            'password' => 'test-password',
        ]);
        $path = $this->useRoster($data);

        try {
            $this->seed();
            $department = Departemen::sole();
            $department->update(['departemen' => 'Current Operations']);
            $this->seed();

            $employee = Karyawan::sole();
            $this->assertSame('000007', $employee->nip);
            $this->assertFalse($employee->status);
            $this->assertSame('staff@example.test', $employee->email);
            $this->assertSame('STAFF', $employee->posisi->kode_posisi);
            $this->assertSame('FIELD', $employee->posisi->divisi->kode_divisi);
            $this->assertSame('Current Operations', $employee->posisi->divisi->departemen->departemen);
            $this->assertSame($employee->divisi_uuid, $employee->posisi->divisi_uuid);
            $this->assertDatabaseCount('users', 2);
            $this->assertTrue(User::where('email', 'staff@example.test')->sole()->hasRole('Employee'));
            $existingAdmin = User::where('email', 'Administrator@example.test')->sole();
            $this->assertNull($existingAdmin->keycloak_enrollment_email);
            $this->assertFalse($existingAdmin->hasRole('admin'));
        } finally {
            unlink($path);
        }
    }

    public function test_conflicting_roster_rolls_back_new_data_and_preserves_existing_records(): void
    {
        $path = $this->useRoster($this->roster());

        try {
            $this->seed();
            $data = $this->roster('another@example.test');
            $data['departments'][] = ['code' => 'FIN', 'name' => 'Finance'];
            file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR));

            try {
                $this->seed();
                $this->fail('Expected the seed to reject the conflicting employee number.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('conflicts with an existing employee number or email', $exception->getMessage());
            }

            $this->assertDatabaseCount('departemens', 1);
            $this->assertDatabaseCount('users', 2);
            $this->assertSame('staff@example.test', Karyawan::sole()->email);
        } finally {
            unlink($path);
        }
    }

    private function roster(string $email = 'staff@example.test'): array
    {
        return [
            'departments' => [[
                'code' => 'OPS',
                'name' => 'Operations',
                'divisions' => [[
                    'code' => 'FIELD',
                    'name' => 'Field',
                    'positions' => [['code' => 'STAFF', 'name' => 'Staff']],
                ]],
            ]],
            'employees' => [[
                'employee_number' => '000007', 'first_name' => 'Field Employee', 'email' => $email,
                'phone' => '0000000007', 'is_active' => false, 'department_code' => 'OPS',
                'division_code' => 'FIELD', 'position_code' => 'STAFF',
            ]],
        ];
    }

    private function useRoster(array $data): string
    {
        $path = tempnam(sys_get_temp_dir(), 'employee-roster-');
        file_put_contents($path, json_encode($data, JSON_THROW_ON_ERROR));
        config(['initial-data.path' => $path]);

        return $path;
    }
}
