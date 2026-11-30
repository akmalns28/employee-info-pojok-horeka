<?php

namespace App\Http\Controllers;

use App\Models\Departemen;
use App\Models\Divisi;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DepartemenController extends OrganizationController
{
    protected const RESOURCE = 'departemen';

    protected const LABEL = 'Departemen';

    protected const MODEL = Departemen::class;

    protected const CODE = 'kode_departemen';

    protected const NAME = 'departemen';

    protected const CHILDREN = ['divisis'];

    public function getAllDepartemen(Request $request)
    {
        return $this->dataTable($request);
    }

    public function create()
    {
        return view('organization.edit', [...$this->viewData(), 'record' => new Departemen, 'divisions' => collect()]);
    }

    public function edit(Request $request, string $uuid)
    {
        $department = Departemen::where('uuid', $uuid)->firstOrFail();
        $department->load(['divisis' => fn ($divisions) => $divisions->withCount('karyawans')->orderBy('nama_divisi')]);

        return $request->expectsJson() ? response()->json($department) : view('organization.edit', [
            ...$this->viewData(), 'record' => $department, 'divisions' => $department->divisis,
        ]);
    }

    public function store(Request $request)
    {
        $this->saveDepartment($request);

        return $this->saved($request, 'Departemen dan divisi berhasil ditambahkan.', 201);
    }

    public function update(Request $request, string $uuid)
    {
        $this->saveDepartment($request, $uuid);

        return $this->saved($request, 'Departemen dan divisi berhasil diperbarui.');
    }

    private function saveDepartment(Request $request, ?string $uuid = null): void
    {
        $data = $request->validate([
            'divisions' => ['sometimes', 'array'],
            'divisions.*' => ['array:uuid,kode_divisi,nama_divisi,is_active'],
            'divisions.*.uuid' => ['nullable', 'uuid', 'distinct'],
            'divisions.*.kode_divisi' => ['required', 'string', 'max:20'],
            'divisions.*.nama_divisi' => ['required', 'string', 'max:100'],
            'divisions.*.is_active' => ['required', 'boolean'],
            'remove_divisions' => ['sometimes', 'array'],
            'remove_divisions.*' => ['required', 'uuid', 'distinct'],
        ]);

        try {
            DB::transaction(function () use ($request, $data, $uuid) {
                $department = $uuid === null ? new Departemen : Departemen::where('uuid', $uuid)->lockForUpdate()->firstOrFail();
                $this->save($request, $department);
                $this->saveDivisions($department, $data['divisions'] ?? [], $data['remove_divisions'] ?? []);
            }, attempts: 3);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[0] ?? null) === '23000' && $data !== []) {
                throw ValidationException::withMessages(['divisions' => 'Divisi masih digunakan atau kode divisi sudah terpakai.']);
            }

            throw $exception;
        }
    }

    private function saveDivisions(Departemen $department, array $rows, array $removed): void
    {
        if ($rows === [] && $removed === []) {
            return;
        }

        $existing = $department->divisis()->lockForUpdate()->get()->keyBy('uuid');
        $submitted = collect($rows)->pluck('uuid')->filter()->all();
        if (array_diff([...$submitted, ...$removed], $existing->keys()->all()) !== [] || array_intersect($submitted, $removed) !== []) {
            throw ValidationException::withMessages(['divisions' => 'Salah satu divisi tidak termasuk dalam departemen ini.']);
        }

        foreach ($removed as $uuid) {
            if ($existing[$uuid]->karyawans()->exists()) {
                throw ValidationException::withMessages(['divisions' => 'Divisi yang masih digunakan tidak dapat dihapus.']);
            }
        }

        $codes = $existing->toBase()->except([...$submitted, ...$removed])->pluck('kode_divisi')->all();
        $codes = array_map(mb_strtoupper(...), [...$codes, ...array_column($rows, 'kode_divisi')]);
        if (count($codes) !== count(array_unique($codes))) {
            throw ValidationException::withMessages(['divisions' => 'Kode divisi harus unik dalam satu departemen.']);
        }

        if ($removed !== []) {
            $department->divisis()->whereIn('uuid', $removed)->delete();
        }
        // Temporary codes allow two existing divisions to exchange codes in the same save.
        foreach ($rows as $row) {
            $division = $existing->get($row['uuid'] ?? '');
            if ($division && strcasecmp($division->kode_divisi, $row['kode_divisi']) !== 0) {
                $division->update(['kode_divisi' => 'TMP-'.Str::random(15)]);
            }
        }
        foreach ($rows as $row) {
            $division = $existing->get($row['uuid'] ?? '') ?? new Divisi;
            $division->fill([
                'kode_divisi' => mb_strtoupper($row['kode_divisi']), 'nama_divisi' => $row['nama_divisi'], 'is_active' => $row['is_active'],
            ]);
            $department->divisis()->save($division);
        }
    }
}
