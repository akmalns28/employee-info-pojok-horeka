<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class PosisiSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(InitialData $data): void
    {
        foreach ($data->departments as $item) {
            $department = InitialData::department($item['code']);
            foreach ($item['divisions'] ?? [] as $divisionData) {
                $division = InitialData::division($department, $divisionData['code']);
                foreach ($divisionData['positions'] ?? [] as $position) {
                    $code = strtoupper($position['code']);
                    if ($division->posisis()->whereRaw('UPPER(kode_posisi) = ?', [$code])->exists()) {
                        continue;
                    }

                    $division->posisis()->firstOrCreate(
                        ['kode_posisi' => $code],
                        ['nama_posisi' => $position['name'], 'is_active' => $position['is_active'] ?? true],
                    );
                }
            }
        }
    }
}
