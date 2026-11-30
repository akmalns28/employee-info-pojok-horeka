<?php

namespace Database\Seeders;

use App\Models\Karyawan;
use Illuminate\Database\Seeder;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(InitialData $data): void
    {
        foreach ($data->employees as $index => $row) {
            $email = strtolower($row['email']);
            $employee = Karyawan::where('nip', $row['employee_number'])->first();
            if (! $employee || strtolower($employee->email) !== $email) {
                throw new RuntimeException('Initial user row '.($index + 1).' does not match an employee record.');
            }

            if ($employee->user_uuid === null) {
                SeededAccount::create($email, $employee->nama_depan, $employee->nama_belakang, 'Employee');
            }
        }
    }
}
