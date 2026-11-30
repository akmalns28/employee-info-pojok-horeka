<?php

namespace App\Http\Controllers;

use App\Models\Departemen;
use App\Models\User;
use App\Support\ManagementTable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Yajra\DataTables\Facades\DataTables;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     */

    public function getAllUser(Request $request)
    {
        $this->checkPermission('user.view');
        $query = User::select(['id', 'uuid', 'nama_depan', 'nama_belakang', 'email', 'is_active'])->with('roles');
        $status = $request->input('filters.status');
        if (in_array($status, ['0', '1'], true)) {
            $query->where('is_active', $status === '1');
        }

        $table = ManagementTable::fullName(DataTables::eloquent($query), 'users')
            ->addColumn('status', fn (User $user) => $user->is_active ? 'Aktif' : 'Nonaktif')
            ->orderColumn('status', 'is_active $1')
            ->addColumn('action', fn (User $user) => view('user.actions', compact('user'))->render())
            ->whitelist(['full_name', 'email', 'status'])
            ->rawColumns(['action'])
            ->only(['uuid', 'full_name', 'email', 'status', 'action']);

        return ManagementTable::respond($request, $query, $table, 'users', ['Nama', 'Email', 'Status'],
            fn (User $user) => [trim($user->nama_depan.' '.$user->nama_belakang), $user->email, $user->is_active ? 'Aktif' : 'Nonaktif']);
    }


    public function index()
    {
        $this->checkPermission('user.view');

        $data['permissionGroups'] = Permission::where('guard_name', 'web')->orderBy('group_name')->orderBy('name')->get()->groupBy('group_name');
        $data['roles'] = Role::where('guard_name', 'web')->with('permissions')->orderBy('name')->get();

        return view('user.index', $data);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $this->checkPermission('user.edit');
        $user = User::with('roles.permissions', 'permissions')->where('uuid', $id)->firstOrFail();
        $user->setAttribute('keycloak_linked', $user->keycloak_subject !== null);
        $user->setAttribute('protected_role', $user->hasAnyRole(['admin', 'super admin']));

        return response()->json($user);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $uuid)
    {
        $this->checkPermission('user.edit');
        $user = User::where('uuid', $uuid)->firstOrFail();

        $validated = $request->validate([
            'nama_depan' => 'required|string|max:100',
            'nama_belakang' => 'nullable|string|max:100',
            'email' => 'required|email|max:254|unique:users,email,' . $user->id,
            'is_active' => 'sometimes|boolean',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'role' => ['nullable', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'permissions' => 'nullable|array',
            'permissions.*' => 'string|exists:permissions,name',
        ]);

        $protectedRole = $user->hasAnyRole(['admin', 'super admin']);
        if ($protectedRole && array_key_exists('role', $validated) && ! $user->hasRole($validated['role'] ?? '')) {
            throw ValidationException::withMessages(['role' => 'Role administrator dilindungi.']);
        }
        if ($user->is($request->user()) && array_key_exists('is_active', $validated) && ! $validated['is_active']) {
            throw ValidationException::withMessages(['is_active' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.']);
        }

        DB::beginTransaction();

        try {
            $payload = [
                'nama_depan' => $validated['nama_depan'],
                'nama_belakang' => $validated['nama_belakang'] ?? null,
                'email' => $user->keycloak_subject === null ? $validated['email'] : $user->email,
            ];

            if ($request->hasFile('avatar')) {
                if ($user->avatar && !str_contains($user->avatar, 'googleusercontent.com') && Storage::disk('public')->exists($user->avatar)) {
                    Storage::disk('public')->delete($user->avatar);
                }

                $payload['avatar'] = $request->file('avatar')->store('user/avatar', 'public');
            }

            $payload['slug'] = Str::slug(trim($validated['nama_depan'] . ' ' . ($validated['nama_belakang'] ?? '')));

            $user->fill($payload);
            if (array_key_exists('is_active', $validated)) {
                $user->is_active = $validated['is_active'];
            }
            $user->save();
            if (!$protectedRole && array_key_exists('role', $validated)) {
                $user->syncRoles($validated['role'] ? [$validated['role']] : []);
            }

            $user->syncPermissions($validated['permissions'] ?? []);
            DB::commit();

            return response()->json([
                'message' => 'Data user berhasil diperbarui.',
            ]);
        } catch (\Throwable $th) {
            DB::rollBack();

            return response()->json(
                [
                    'message' => 'Terjadi kesalahan saat memperbarui data.',
                    'error' => $th->getMessage(),
                ],
                500,
            );
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $this->checkPermission('user.delete');
        $user = User::where('uuid', $id)->firstOrFail();
        abort_if($user->hasAnyRole(['admin', 'super admin']), 403, 'Akun administrator dilindungi.');

        try {
            if (! $user->karyawan()->exists()) {
                $user->delete();

                return response()->json(['success' => 'Data Berhasil Dihapus']);
            }
        } catch (QueryException $exception) {
            if (! $user->karyawan()->exists()) {
                throw $exception;
            }
        }

        return response()->json(['message' => 'Akun tidak dapat dihapus karena terhubung ke karyawan.'], 422);
    }

    public function editProfile()
    {
        $this->checkPermission('user.profile');
        $data['departemen'] = Departemen::all();
        return view('auth.lengkapi-data', $data);
    }

    public function updateProfile(Request $request)
    {
        $this->checkPermission('user.profile');
        $request->validate([
            'nip' => 'required|unique:users,nip,' . auth()->id(),
            'no_hp' => 'required|unique:users,no_hp,' . auth()->id(),
            'departemen_uuid' => 'required|exists:departemens,uuid',
        ]);

        $user = auth()->user();
        $user->update([
            'nip' => $request->nip,
            'no_hp' => $request->no_hp,
            'departemen_uuid' => $request->departemen_uuid,
            'status' => 'aktif',
        ]);

        return redirect()->route('dashboard')->with('success', 'Profil berhasil dilengkapi!');
    }
}
