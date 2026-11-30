<?php

namespace Database\Seeders;

use App\Models\Departemen;
use App\Models\Divisi;
use App\Models\Karyawan;
use Illuminate\Support\Facades\Validator;
use JsonException;
use RuntimeException;

final class InitialData
{
    public readonly array $departments;

    public readonly array $employees;

    public function __construct()
    {
        $data = self::validate($this->read());
        $this->departments = $data['departments'];
        $this->employees = $data['employees'];
    }

    private function read(): mixed
    {
        $path = config('initial-data.path');
        if (filled($path)) {
            if (! is_string($path)) {
                throw new RuntimeException('INITIAL_DATA_PATH must be a file path.');
            }
            $resolvedPath = is_file($path) ? $path : base_path($path);
            if (! is_file($resolvedPath) || ! is_readable($resolvedPath)) {
                throw new RuntimeException('INITIAL_DATA_PATH must point to a readable JSON file.');
            }

            try {
                return json_decode(file_get_contents($resolvedPath), true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new RuntimeException('The initial data file must contain valid JSON.');
            }
        }

        $setting = config('initial-data.use_samples');
        $sampleEnabled = blank($setting)
            ? app()->environment('local', 'testing')
            : filter_var($setting, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($sampleEnabled === null) {
            throw new RuntimeException('INITIAL_DATA_USE_SAMPLES must be true or false.');
        }

        return $sampleEnabled && ! Departemen::exists() && ! Karyawan::exists()
            ? require database_path('data/initial-sample.php')
            : ['departments' => [], 'employees' => []];
    }

    private static function validate(mixed $raw): array
    {
        $code = ['required', 'string', 'max:20', 'alpha_dash'];
        $name = ['required', 'string', 'max:100'];
        $validated = Validator::make(is_array($raw) ? $raw : [], [
            'departments' => ['present', 'array'],
            'departments.*' => ['array:code,name,is_active,divisions'],
            'departments.*.code' => $code,
            'departments.*.name' => $name,
            'departments.*.is_active' => ['sometimes', 'boolean'],
            'departments.*.divisions' => ['sometimes', 'array'],
            'departments.*.divisions.*' => ['array:code,name,is_active,positions'],
            'departments.*.divisions.*.code' => $code,
            'departments.*.divisions.*.name' => $name,
            'departments.*.divisions.*.is_active' => ['sometimes', 'boolean'],
            'departments.*.divisions.*.positions' => ['sometimes', 'array'],
            'departments.*.divisions.*.positions.*' => ['array:code,name,is_active'],
            'departments.*.divisions.*.positions.*.code' => $code,
            'departments.*.divisions.*.positions.*.name' => $name,
            'departments.*.divisions.*.positions.*.is_active' => ['sometimes', 'boolean'],
            'employees' => ['present', 'array'],
            'employees.*' => ['array:employee_number,first_name,last_name,email,phone,is_active,department_code,division_code,position_code'],
            'employees.*.employee_number' => ['required', 'string', 'max:50', 'distinct'],
            'employees.*.first_name' => $name,
            'employees.*.last_name' => ['nullable', 'string', 'max:100'],
            'employees.*.email' => ['required', 'email', 'max:100', 'distinct:ignore_case'],
            'employees.*.phone' => ['required', 'string', 'max:20', 'distinct'],
            'employees.*.is_active' => ['sometimes', 'boolean'],
            'employees.*.department_code' => $code,
            'employees.*.division_code' => $code,
            'employees.*.position_code' => $code,
        ])->validate();

        self::ensureUniqueCodes($validated['departments']);
        foreach ($validated['departments'] as $department) {
            self::ensureUniqueCodes($department['divisions'] ?? []);
            foreach ($department['divisions'] ?? [] as $division) {
                self::ensureUniqueCodes($division['positions'] ?? []);
            }
        }

        return $validated;
    }

    private static function ensureUniqueCodes(array $records): void
    {
        $codes = array_map(strtoupper(...), array_column($records, 'code'));
        if (count($codes) !== count(array_unique($codes))) {
            throw new RuntimeException('Initial organization data contains duplicate codes in the same scope.');
        }
    }

    public static function department(string $code): Departemen
    {
        return Departemen::whereRaw('UPPER(kode_departemen) = ?', [strtoupper($code)])->firstOrFail();
    }

    public static function division(Departemen $department, string $code): Divisi
    {
        return $department->divisis()->whereRaw('UPPER(kode_divisi) = ?', [strtoupper($code)])->firstOrFail();
    }
}
