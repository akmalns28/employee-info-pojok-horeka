<?php

namespace Database\Seeders;

use App\Models\Karyawan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class EmployeeSeeder extends Seeder
{
    public function run(InitialData $data): void
    {
        DB::transaction(function () use ($data) {
            foreach ($data->employees as $index => $row) {
                $email = strtolower($row['email']);
                $existing = Karyawan::where('nip', $row['employee_number'])
                    ->orWhereRaw('LOWER(email) = ?', [$email])->limit(2)->lockForUpdate()->get();

                if ($existing->isNotEmpty()) {
                    $employee = $existing->first();
                    if ($existing->count() !== 1 || $employee->nip !== $row['employee_number'] || strtolower($employee->email) !== $email) {
                        throw new RuntimeException('Initial employee row '.($index + 1).' conflicts with an existing employee number or email.');
                    }

                    continue;
                }

                $department = InitialData::department($row['department_code']);
                $division = InitialData::division($department, $row['division_code']);
                $position = $division->posisis()->whereRaw('UPPER(kode_posisi) = ?', [strtoupper($row['position_code'])])->firstOrFail();

                $position->karyawans()->create([
                    'nip' => $row['employee_number'],
                    'nama_depan' => $row['first_name'],
                    'nama_belakang' => $row['last_name'] ?? null,
                    'email' => $email,
                    'no_hp' => $row['phone'],
                    'status' => $row['is_active'] ?? true,
                ]);
            }
        });
    }
}
