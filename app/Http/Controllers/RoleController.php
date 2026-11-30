<?php

namespace App\Http\Controllers;

use App\Support\ManagementTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Yajra\DataTables\Facades\DataTables;

class RoleController extends Controller
{
    public function index()
    {
        $this->checkPermission('role.view');

        return view('role.index');
    }

    public function getAllRole(Request $request)
    {
        $this->checkPermission('role.view');
        $query = Role::where('roles.guard_name', 'web')->with('permissions')->withCount('permissions');
        $table = DataTables::eloquent($query)
            ->addColumn('action', fn (Role $role) => view('role.actions', ['role' => $role, 'protected' => $this->isProtected($role->name)])->render())
            ->whitelist(['name', 'permissions_count'])
            ->rawColumns(['action'])
            ->only(['id', 'name', 'permissions_count', 'action']);

        return ManagementTable::respond($request, $query, $table, 'roles', ['Role', 'Jumlah permission', 'Permission'],
            fn (Role $role) => [$role->name, $role->permissions_count, $role->permissions->pluck('name')->sort()->implode(', ')]);
    }

    public function create()
    {
        $this->checkPermission('role.create');

        return $this->form(new Role);
    }

    public function store(Request $request)
    {
        $this->checkPermission('role.create');
        $this->saveRole($request, new Role(['guard_name' => 'web']));

        return $this->saved($request, 'Role berhasil ditambahkan.', 201);
    }

    public function edit(Request $request, Role $role)
    {
        $this->checkPermission('role.edit');
        abort_unless($role->guard_name === 'web', 404);

        return $request->expectsJson() ? response()->json($role->load('permissions')) : $this->form($role);
    }

    public function update(Request $request, Role $role)
    {
        $this->checkPermission('role.edit');
        abort_unless($role->guard_name === 'web', 404);
        $this->saveRole($request, $role);

        return $this->saved($request, 'Role berhasil diperbarui.');
    }

    public function destroy(Request $request, Role $role)
    {
        $this->checkPermission('role.delete');
        abort_unless($role->guard_name === 'web', 404);

        DB::transaction(function () use ($role) {
            $locked = Role::whereKey($role->id)->lockForUpdate()->firstOrFail();
            $this->ensureEditable($locked);
            if ($locked->users()->exists()) {
                throw ValidationException::withMessages(['role' => 'Role masih digunakan oleh akun.']);
            }
            $locked->delete();
        });

        return $this->saved($request, 'Role berhasil dihapus.');
    }

    private function form(Role $role)
    {
        $groups = Permission::where('guard_name', 'web')->orderBy('group_name')->orderBy('name')->get()->groupBy('group_name');

        return view('role.form', [
            'role' => $role,
            'groups' => $groups,
            'assigned' => $role->exists ? $role->permissions()->pluck('name')->all() : [],
            'protected' => $this->isProtected($role->name ?? ''),
        ]);
    }

    private function saveRole(Request $request, Role $role): void
    {
        if ($role->exists) {
            $this->ensureEditable($role);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles')->where('guard_name', 'web')->ignore($role->id)],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
        ]);
        if ($this->isProtected($data['name'])) {
            throw ValidationException::withMessages(['name' => 'Nama role ini dicadangkan untuk administrator.']);
        }

        DB::transaction(function () use ($role, $data) {
            if ($role->exists) {
                $role = Role::whereKey($role->id)->lockForUpdate()->firstOrFail();
                $this->ensureEditable($role);
            }
            $role->name = $data['name'];
            $role->save();
            $role->syncPermissions($data['permissions'] ?? []);
        });
    }

    private function ensureEditable(Role $role): void
    {
        abort_if($this->isProtected($role->name), 403, 'Role administrator dilindungi.');
    }

    private function isProtected(string $name): bool
    {
        return in_array(mb_strtolower(trim($name)), ['admin', 'super admin'], true);
    }

    private function saved(Request $request, string $message, int $status = 200)
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], $status)
            : redirect()->route('role.index')->with('success', $message);
    }
}
