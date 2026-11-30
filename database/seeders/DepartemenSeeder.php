<?php

namespace Database\Seeders;

use App\Models\Departemen;
use Illuminate\Database\Seeder;

class DepartemenSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(InitialData $data): void
    {
        foreach ($data->departments as $item) {
            $code = strtoupper($item['code']);
            if (Departemen::whereRaw('UPPER(kode_departemen) = ?', [$code])->exists()) {
                continue;
            }

            Departemen::firstOrCreate(
                ['kode_departemen' => $code],
                ['departemen' => $item['name'], 'is_active' => $item['is_active'] ?? true],
            );
        }
    }
}
