<?php

namespace App\Http\Controllers;

use App\Models\Departemen;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DepartemenController extends OrganizationController
{
    protected const RESOURCE = 'departemen';
    protected const LABEL = 'Departemen & Divisi';
    protected const MODEL = Departemen::class;
    protected const CODE = 'kode_departemen';
    protected const NAME = 'departemen';
    protected const CHILDREN = ['divisis'];

    protected function relations(): array
    {
        return ['divisis' => fn ($divisions) => $divisions->withExists('karyawans')->orderBy('nama_divisi')];
    }

    protected function matchSearch(Builder $query, string $pattern): void
    {
        parent::matchSearch($query, $pattern);
        $query->orWhereHas('divisis', fn (Builder $divisions) => $divisions->whereLike('kode_divisi', $pattern)
            ->orWhereLike('nama_divisi', $pattern));
    }

    protected function save(Request $request, Model $record): void
    {
        $data = $request->validate([
            'divisions' => ['sometimes', 'array'],
            'divisions.*' => ['array:uuid,kode_divisi,nama_divisi,is_active'],
            'divisions.*.uuid' => ['nullable', 'uuid', 'distinct:ignore_case'],
            'divisions.*.kode_divisi' => ['required', 'string', 'max:20', 'distinct:ignore_case'],
            'divisions.*.nama_divisi' => ['required', 'string', 'max:100'],
            'divisions.*.is_active' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($request, $record, $data) {
            if ($record->exists) {
                $record = Departemen::query()->lockForUpdate()->findOrFail($record->getKey());
            }

            parent::save($request, $record);
            if ($request->has('divisions') || $request->boolean('divisions_present')) {
                try {
                    $this->saveDivisions($record, $data['divisions'] ?? []);
                } catch (UniqueConstraintViolationException) {
                    throw ValidationException::withMessages(['divisions' => 'Kode divisi harus unik di dalam departemen.']);
                }
            }
        });
    }

    private function saveDivisions(Departemen $department, array $rows): void
    {
        $current = $department->divisis()->lockForUpdate()->get()->toBase()->keyBy('uuid');
        $submitted = collect($rows)->pluck('uuid')->filter()->all();

        foreach ($rows as $index => $row) {
            if (isset($row['uuid']) && ! $current->has($row['uuid'])) {
                throw ValidationException::withMessages(['divisions.'.$index.'.uuid' => 'Divisi tidak termasuk dalam departemen ini.']);
            }
        }

        $removed = $current->except($submitted);
        if ($department->divisis()->whereIn('uuid', $removed->keys())->has('karyawans')->exists()) {
            $this->divisionInUse();
        }
        foreach ($removed as $division) {
            try {
                $division->delete();
            } catch (QueryException $exception) {
                if ($division->karyawans()->exists()) {
                    $this->divisionInUse();
                }

                throw $exception;
            }
        }

        // Free changed codes before applying the final values so two rows can swap codes.
        foreach ($rows as $row) {
            $division = $current->get($row['uuid'] ?? '');
            if ($division && mb_strtoupper($division->kode_divisi) !== mb_strtoupper($row['kode_divisi'])) {
                $division->update(['kode_divisi' => '~'.Str::upper(Str::random(19))]);
            }
        }

        foreach ($rows as $row) {
            $values = [
                'kode_divisi' => mb_strtoupper($row['kode_divisi']),
                'nama_divisi' => $row['nama_divisi'],
                'is_active' => $row['is_active'],
            ];
            $division = $current->get($row['uuid'] ?? '');
            if ($division) {
                $division->update($values);
            } else {
                $department->divisis()->create($values);
            }
        }
    }

    private function divisionInUse(): never
    {
        throw ValidationException::withMessages(['divisions' => 'Divisi yang masih digunakan karyawan tidak dapat dihapus.']);
    }

    public function getAllDepartemen(Request $request)
    {
        return $this->dataTable($request);
    }
}
