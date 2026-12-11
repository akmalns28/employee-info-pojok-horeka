<?php

namespace App\Services;

use App\Models\Divisi;
use App\Models\Karyawan;
use App\Models\Posisi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class EmployeeOrganization
{
    public function importAssignments(array $row, ?Karyawan $employee): array
    {
        return [
            'uuid_posisi' => $this->resolveImportPosition($row['posisi'], $employee)->uuid,
            'divisi_uuid' => $this->resolveImportDivision($row['divisi'], $row['departemen'], $employee)->uuid,
        ];
    }

    private function resolveImportPosition(string $position, ?Karyawan $employee): Posisi
    {
        if ($position === '' && $employee) {
            return $employee->posisi;
        }
        if ($position === '') {
            throw ValidationException::withMessages(['posisi' => 'Posisi wajib diisi.']);
        }

        $matches = Posisi::whereRaw('LOWER(kode_posisi) = ?', [mb_strtolower($position)])->limit(2)->get();
        if ($matches->isEmpty()) {
            $matches = Posisi::whereRaw('LOWER(nama_posisi) = ?', [mb_strtolower($position)])->limit(2)->get();
        }
        if ($matches->count() !== 1) {
            throw ValidationException::withMessages(['posisi' => 'Posisi tidak ditemukan atau tidak unik. Gunakan kode posisi.']);
        }

        $selected = $matches->first();
        if ($selected->uuid !== $employee?->uuid_posisi && ! $selected->is_active) {
            throw ValidationException::withMessages(['posisi' => 'Pilih posisi yang aktif.']);
        }

        return $selected;
    }

    private function resolveImportDivision(string $division, string $department, ?Karyawan $employee): Divisi
    {
        if ($division === '' && $department === '' && $employee) {
            return $employee->divisi;
        }
        if ($division === '' && ! $employee) {
            throw ValidationException::withMessages(['divisi' => 'Divisi wajib diisi untuk karyawan baru.']);
        }

        $query = Divisi::with('departemen');
        if ($division !== '') {
            $this->matchNameOrCode($query, 'nama_divisi', 'kode_divisi', $division);
        } else {
            $query->where('uuid', $employee->divisi_uuid);
        }
        if ($department !== '') {
            $query->whereHas('departemen', fn (Builder $departments) => $this->matchNameOrCode($departments, 'departemen', 'kode_departemen', $department));
        }

        $matches = $query->limit(2)->get();
        if ($matches->count() !== 1) {
            throw ValidationException::withMessages([
                'divisi' => 'Divisi tidak ditemukan atau tidak unik. Gunakan kode departemen dan divisi.',
            ]);
        }

        $selected = $matches->first();
        if ($selected->uuid !== $employee?->divisi_uuid && (! $selected->is_active || ! $selected->departemen->is_active)) {
            throw ValidationException::withMessages(['divisi' => 'Pilih divisi dan departemen yang aktif.']);
        }

        return $selected;
    }

    private function matchNameOrCode(Builder $query, string $name, string $code, string $value): void
    {
        $value = mb_strtolower($value);
        $query->where(fn (Builder $items) => $items->whereRaw("LOWER({$name}) = ?", [$value])
            ->orWhereRaw("LOWER({$code}) = ?", [$value]));
    }
}
