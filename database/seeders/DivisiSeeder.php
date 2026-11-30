<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DivisiSeeder extends Seeder
{
    public function run(InitialData $data): void
    {
        foreach ($data->departments as $item) {
            $department = InitialData::department($item['code']);

            foreach ($item['divisions'] ?? [] as $division) {
                $department->divisis()->firstOrCreate(
                    [
                        'kode_divisi' => strtoupper(trim($division['code'])),
                    ],
                    [
                        'nama_divisi' => $division['name'],
                        'is_active' => $division['is_active'] ?? true,
                    ],
                );
            }
        }
    }
}
