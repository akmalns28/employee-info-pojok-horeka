<?php

namespace App\Http\Controllers;

use App\Support\ManagementTable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Yajra\DataTables\Facades\DataTables;

class PermissionsController extends Controller
{
    public function index()
    {
        $this->checkPermission('permission.view');

        return $this->indexRedirect();
    }

    public function getAllPermissions(Request $request)
    {
        $this->checkPermission('permission.view');
        $query = Permission::where('permissions.guard_name', 'web')->withCount(['roles', 'users']);
        if ($request->filled('filters.group_name')) {
            $query->where('group_name', $request->string('filters.group_name')->toString());
        }
        $table = DataTables::eloquent($query)
            ->addColumn('action', fn (Permission $permission) => view('role.permission-actions', compact('permission'))->render())
            ->whitelist(['name', 'group_name', 'roles_count', 'users_count'])
            ->rawColumns(['action'])
            ->only(['id', 'name', 'group_name', 'roles_count', 'users_count', 'action']);

        return ManagementTable::respond($request, $query, $table, 'permissions', ['Permission', 'Modul', 'Role', 'Akun'],
            fn (Permission $permission) => [$permission->name, $permission->group_name, $permission->roles_count, $permission->users_count]);
    }

    public function create()
    {
        $this->checkPermission('permission.create');

        return view('role.permission-form', ['permission' => new Permission]);
    }

    public function store(Request $request)
    {
        $this->checkPermission('permission.create');
        $data = $request->validate([
            'group_name' => ['required', 'string', 'max:255'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['required', 'string', 'max:255', 'distinct', Rule::unique('permissions', 'name')->where('guard_name', 'web')],
        ]);

        DB::transaction(function () use ($data) {
            foreach ($data['permissions'] as $name) {
                Permission::create(['name' => $name, 'group_name' => $data['group_name'], 'guard_name' => 'web']);
            }
        });

        return $this->saved($request, 'Permission berhasil ditambahkan.', 201);
    }

    public function edit(Request $request, string $id)
    {
        $this->checkPermission('permission.edit');
        $permission = $this->permission($id);

        return $request->expectsJson() ? response()->json($permission) : view('role.permission-form', compact('permission'));
    }

    public function update(Request $request, string $id)
    {
        $this->checkPermission('permission.edit');
        DB::transaction(function () use ($request, $id) {
            $permission = $this->permission($id, lock: true);
            $data = $request->validate([
                'name' => ['required', 'string', 'max:255', Rule::unique('permissions')->where('guard_name', 'web')->ignore($permission->id)],
                'group_name' => ['required', 'string', 'max:255'],
            ]);
            if ($permission->name !== $data['name']) {
                $this->ensureUnassigned($permission);
            }
            $permission->update($data);
        });

        return $this->saved($request, 'Permission berhasil diperbarui.');
    }

    public function destroy(Request $request, string $id)
    {
        $this->checkPermission('permission.delete');
        DB::transaction(function () use ($id) {
            $permission = $this->permission($id, lock: true);
            $this->ensureUnassigned($permission);
            $permission->delete();
        });

        return $this->saved($request, 'Permission berhasil dihapus.');
    }

    private function permission(string $id, bool $lock = false): Permission
    {
        $query = Permission::where('guard_name', 'web');
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->findOrFail($id);
    }

    private function ensureUnassigned(Permission $permission): void
    {
        if ($permission->roles()->exists() || $permission->users()->exists()) {
            throw ValidationException::withMessages(['name' => 'Permission masih digunakan oleh role atau akun.']);
        }
    }

    private function indexRedirect()
    {
        return redirect()->route('role.index');
    }

    private function saved(Request $request, string $message, int $status = 200)
    {
        return $request->expectsJson()
            ? response()->json(['message' => $message], $status)
            : $this->indexRedirect()->with('success', $message);
    }
}
