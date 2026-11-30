<?php

namespace Tests\Feature;

use App\Models\Departemen;
use App\Models\Karyawan;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ManagementWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config(['services.keycloak.base_url' => 'https://sso.example.test', 'services.keycloak.realm' => 'company-dev']);
        $this->seed([PermissionSeeder::class, RoleSeeder::class]);
    }

    public function test_single_role_table_and_form_preserve_grants_and_protect_administrators(): void
    {
        $admin = $this->signIn();
        $this->get(route('role.index'))->assertOk()->assertSeeText('Role & Permission');
        $this->get(route('permissions.index'))->assertRedirect(route('role.index'));
        $this->get(route('role.index', ['tab' => 'permissions']))->assertOk()
            ->assertSee('id="roles-table"', escape: false)->assertDontSee('id="permissions-table"', escape: false);
        $this->get(route('role.create'))->assertOk()->assertSee('data-permission-all', escape: false)
            ->assertSee('data-permission-global', escape: false);

        $this->postJson(route('role.store'), ['name' => 'Auditor', 'permissions' => ['karyawan.view', 'dashboard.view']])->assertCreated();
        $role = Role::findByName('Auditor');
        $this->get(route('role.edit', $role))->assertOk()->assertSeeText('Edit Role');
        $this->putJson(route('role.update', $role), ['name' => 'Modified', 'permissions' => ['missing.permission']])->assertUnprocessable();
        $this->assertSame('Auditor', $role->fresh()->name);
        $this->assertEqualsCanonicalizing(['karyawan.view', 'dashboard.view'], $role->permissions->pluck('name')->all());

        $this->putJson(route('role.update', $role), ['name' => 'Reviewer', 'permissions' => ['karyawan.view']])->assertOk();
        $this->assertEquals(['karyawan.view'], $role->fresh()->permissions->pluck('name')->all());
        $admin->assignRole($role);
        $this->deleteJson(route('role.destroy', $role))->assertUnprocessable();

        $administrator = Role::findByName('admin');
        $this->get(route('role.edit', $administrator))->assertOk()->assertSeeText('Lihat Role')->assertDontSeeText('Simpan')
            ->assertDontSee('data-permission-global', escape: false);
        $this->putJson(route('role.update', $administrator), ['name' => 'Other', 'permissions' => []])->assertForbidden();
        $this->deleteJson(route('role.destroy', $administrator))->assertForbidden();
        $this->postJson(route('role.store'), ['name' => 'ADMIN'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->deleteJson(route('user.destroy', $admin->uuid))->assertForbidden();
        $profile = ['nama_depan' => $admin->nama_depan, 'email' => $admin->email];
        $this->putJson(route('user.update', $admin->uuid), [...$profile, 'role' => 'user'])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->putJson(route('user.update', $admin->uuid), [...$profile, 'is_active' => false])->assertUnprocessable()->assertJsonValidationErrors('is_active');
        $this->assertTrue($admin->fresh()->hasRole('admin'));
    }

    public function test_permission_catalog_retains_assignments_and_can_regroup_a_permission(): void
    {
        $this->signIn();
        $this->postJson(route('permissions.store'), ['group_name' => 'audit', 'permissions' => ['audit.custom']])->assertCreated();
        $permission = Permission::findByName('audit.custom');
        $this->getJson(route('permissions.edit', $permission))->assertOk()->assertJsonPath('name', 'audit.custom');

        Role::findByName('admin')->givePermissionTo($permission);
        $this->putJson(route('permissions.update', $permission), ['name' => 'audit.custom', 'group_name' => 'reporting'])->assertOk();
        $this->putJson(route('permissions.update', $permission), ['name' => 'audit.changed', 'group_name' => 'reporting'])->assertUnprocessable();
        $this->deleteJson(route('permissions.destroy', $permission))->assertUnprocessable();
        $this->assertSame('reporting', $permission->fresh()->group_name);
        $this->assertTrue(Role::findByName('admin')->hasPermissionTo('audit.custom'));
    }

    public function test_department_form_saves_divisions_and_explicit_removals_atomically(): void
    {
        $this->signIn();
        $data = [
            'kode_departemen' => 'OPS', 'departemen' => 'Operations', 'is_active' => true,
            'divisions' => [
                ['kode_divisi' => 'FIELD', 'nama_divisi' => 'Field', 'is_active' => true],
                ['kode_divisi' => 'OFFICE', 'nama_divisi' => 'Office', 'is_active' => false],
            ],
        ];
        $this->postJson(route('departemen.store'), $data)->assertCreated();
        $department = Departemen::sole();
        $divisions = $department->divisis->keyBy('kode_divisi');
        $field = $divisions['FIELD'];
        $office = $divisions['OFFICE'];
        $position = $field->posisis()->create(['kode_posisi' => 'STAFF', 'nama_posisi' => 'Staff']);

        $this->get(route('departemen.create'))->assertOk()->assertSee('data-add-division', escape: false);
        $this->get(route('divisi.edit', $field->uuid))->assertRedirect(route('departemen.edit', $department->uuid));
        $this->get(route('departemen.edit', $department->uuid))->assertOk()->assertSee('data-remove-division disabled', escape: false);

        $updated = [
            ...$data, 'departemen' => 'Updated Operations',
            'divisions' => [
                [...$data['divisions'][0], 'uuid' => $field->uuid, 'kode_divisi' => 'OFFICE'],
                [...$data['divisions'][1], 'uuid' => $office->uuid, 'kode_divisi' => 'FIELD'],
            ],
        ];
        $this->putJson(route('departemen.update', $department->uuid), $updated)->assertOk();
        $this->assertSame('OFFICE', $field->fresh()->kode_divisi);
        $this->assertSame('FIELD', $office->fresh()->kode_divisi);
        $this->assertSame($field->uuid, $position->fresh()->divisi_uuid);

        $this->putJson(route('departemen.update', $department->uuid), [
            ...$data, 'departemen' => 'Should Roll Back', 'divisions' => [], 'remove_divisions' => [$field->uuid],
        ])->assertUnprocessable()->assertJsonValidationErrors('divisions');
        $this->assertSame('Updated Operations', $department->fresh()->departemen);
        $this->assertSame(2, $department->divisis()->count());

        $this->putJson(route('departemen.update', $department->uuid), [
            ...$data, 'divisions' => [], 'remove_divisions' => [$office->uuid],
        ])->assertOk();
        $this->assertSame(1, $department->divisis()->count());
        $this->assertSame($field->uuid, $department->divisis()->sole()->uuid);
    }

    public function test_nested_validation_rolls_back_department_creation_and_rejects_foreign_rows(): void
    {
        $this->signIn();
        $row = ['kode_divisi' => 'FIELD', 'nama_divisi' => 'Field', 'is_active' => true];
        $data = ['kode_departemen' => 'OPS', 'departemen' => 'Operations', 'is_active' => true];
        $this->postJson(route('departemen.store'), [
            ...$data, 'divisions' => [$row, [...$row, 'kode_divisi' => 'field']],
        ])->assertUnprocessable();
        $this->assertDatabaseEmpty('departemens');

        $operations = Departemen::create($data);
        $finance = Departemen::create(['kode_departemen' => 'FIN', 'departemen' => 'Finance']);
        $division = $finance->divisis()->create($row);
        $this->putJson(route('departemen.update', $operations->uuid), [
            ...$data, 'departemen' => 'Should Roll Back', 'divisions' => [[...$row, 'uuid' => $division->uuid]],
        ])->assertUnprocessable();
        $this->assertSame('Operations', $operations->fresh()->departemen);
        $this->assertSame($finance->uuid, $division->fresh()->uuid_departemen);
    }

    public function test_tables_page_filter_sort_and_export_only_the_authorized_columns(): void
    {
        $this->signIn();
        $department = Departemen::create(['kode_departemen' => 'OPS', 'departemen' => 'Operations']);
        $division = $department->divisis()->create(['kode_divisi' => 'FIELD', 'nama_divisi' => 'Field']);
        $position = $division->posisis()->create(['kode_posisi' => 'STAFF', 'nama_posisi' => 'Staff']);
        foreach ([
            ['Zoe Sample', '00001', 1], ['Adam Sample', '00002', 1],
            ['Closed Sample', '00003', 0], ['Other Employee', '00004', 1],
        ] as [$name, $nip, $status]) {
            [$first, $last] = explode(' ', $name);
            Karyawan::create([
                'uuid_posisi' => $position->uuid, 'nip' => $nip, 'nama_depan' => $first, 'nama_belakang' => $last,
                'email' => $nip.'@example.test', 'no_hp' => '0812'.$nip, 'status' => $status,
            ]);
        }

        foreach ([
            'role.getAllRole' => 'name',
            'permissions.getAllPermissions' => 'name',
            'departemen.getAllDepartemen' => 'division_names',
            'posisi.getAllPosisi' => 'parent_name',
            'user.getAllUser' => 'full_name',
        ] as $route => $column) {
            $response = $this->postJson(route($route), $this->tablePayload([$column]));
            $response->assertOk()->assertJsonPath('draw', 1)->assertJsonStructure(['data' => [[$column, 'action']]]);
            $this->assertStringContainsString('dropdown-menu', $response->json('data.0.action'));
        }

        $payload = [
            ...$this->tablePayload(['full_name', 'department_name', 'nip'], 'Sample'),
            'filters' => ['status' => '1', 'departemen_uuid' => $department->uuid], 'length' => 1,
        ];
        $response = $this->postJson(route('karyawan.getAllKaryawan'), $payload);
        $this->assertArrayNotHasKey('error', $response->json(), (string) $response->json('error'));
        $response->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('recordsFiltered', 2)
            ->assertJsonPath('data.0.full_name', 'Adam Sample');
        $csv = $this->post(route('karyawan.getAllKaryawan'), [...$payload, 'export' => '1']);
        $csv->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('00002,"Adam Sample"', $csv->streamedContent());
        $this->assertStringContainsString('00001,"Zoe Sample"', $csv->streamedContent());
        $this->assertStringNotContainsString('Closed Sample', $csv->streamedContent());
        $this->assertStringNotContainsString('Other Employee', $csv->streamedContent());
        $this->assertStringNotContainsString('dropdown-menu', $csv->streamedContent());
        $this->postJson(route('karyawan.getAllKaryawan'), $this->tablePayload(['nip'], '081200002'))
            ->assertOk()->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.nip', '00002');

        Role::create(['name' => '=1+2', 'guard_name' => 'web']);
        $roleCsv = $this->post(route('role.getAllRole'), [...$this->tablePayload(['name']), 'export' => '1'])->streamedContent();
        $this->assertStringContainsString("'=1+2", $roleCsv);
    }

    public function test_non_admin_cannot_manage_or_export_admin_records(): void
    {
        $user = $this->signIn('user');
        $user->givePermissionTo(['role.view', 'role.edit', 'departemen.view', 'departemen.edit']);
        $this->postJson(route('role.getAllRole'), ['export' => true])->assertForbidden();
        $this->putJson(route('role.update', Role::findByName('user')), ['name' => 'admin'])->assertForbidden();
        $this->postJson(route('departemen.store'), [])->assertForbidden();
    }

    private function tablePayload(array $columns, string $search = ''): array
    {
        return [
            'draw' => 1, 'start' => 0, 'length' => 10, 'search' => ['value' => $search, 'regex' => 'false'],
            'columns' => array_map(fn ($column) => [
                'data' => $column, 'name' => $column, 'searchable' => 'true', 'orderable' => 'true',
                'search' => ['value' => '', 'regex' => 'false'],
            ], $columns),
            'order' => [['column' => 0, 'dir' => 'asc']],
        ];
    }

    private function signIn(string $role = 'admin'): User
    {
        $issuer = 'https://sso.example.test/realms/company-dev';
        $user = User::create(['slug' => 'manager', 'nama_depan' => 'Manager', 'email' => 'manager@example.test', 'password' => 'test-password']);
        $user->forceFill(['keycloak_issuer' => $issuer, 'keycloak_subject' => 'manager', 'keycloak_verified_at' => now()])->save();
        $user->assignRole($role);
        $user = $user->fresh();
        $this->actingAs($user)->withSession(['keycloak.identity' => [$issuer, 'manager']]);

        return $user;
    }
}
