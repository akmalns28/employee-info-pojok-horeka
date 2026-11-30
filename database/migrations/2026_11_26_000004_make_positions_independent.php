<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            // Existing UUID columns become the employee's independent foreign keys.
            DB::table('karyawans')->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('posisis')->whereColumn('posisis.uuid', 'karyawans.uuid_posisi')
                    ->whereColumn('posisis.divisi_uuid', 'karyawans.divisi_uuid');
            })->update([
                'divisi_uuid' => DB::raw('(SELECT posisis.divisi_uuid FROM posisis WHERE posisis.uuid = karyawans.uuid_posisi)'),
            ]);

            $this->makePositionCodesUnique();
        });

        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $hasDivisionIndex = Schema::hasIndex('karyawans', ['divisi_uuid']);
        Schema::table('karyawans', function (Blueprint $table) use ($sqlite, $hasDivisionIndex) {
            $table->dropForeign($sqlite ? ['uuid_posisi', 'divisi_uuid'] : 'employees_position_division_foreign');
            $table->dropIndex('employees_position_division_index');
            $table->index('uuid_posisi');
            if (! $hasDivisionIndex) {
                $table->index('divisi_uuid');
            }
            $table->foreign('uuid_posisi')->references('uuid')->on('posisis')->restrictOnDelete();
        });

        Schema::table('posisis', function (Blueprint $table) {
            $table->dropForeign(['divisi_uuid']);
            $table->dropUnique(['divisi_uuid', 'kode_posisi']);
            $table->dropUnique(['uuid', 'divisi_uuid']);
            $table->dropColumn('divisi_uuid');
            $table->unique('kode_posisi');
        });
    }

    private function makePositionCodesUnique(): void
    {
        foreach (DB::table('posisis')->select('id', 'kode_posisi')->lazyById() as $position) {
            $code = $position->kode_posisi;
            $positions = DB::table('posisis');
            if (! (clone $positions)->where('id', '<', $position->id)->whereRaw('UPPER(kode_posisi) = UPPER(?)', [$code])->exists()) {
                continue;
            }

            // Keep both position records and their employee assignments.
            $suffix = '-'.$position->id;
            $newCode = mb_substr($code, 0, 20 - strlen($suffix)).$suffix;
            while ((clone $positions)->whereRaw('UPPER(kode_posisi) = UPPER(?)', [$newCode])->exists()) {
                $suffix .= 'X';
                $newCode = mb_substr($code, 0, max(0, 20 - strlen($suffix))).$suffix;
            }
            $positions->where('id', $position->id)->update(['kode_posisi' => $newCode]);
        }
    }

    public function down(): void
    {
        throw new LogicException('Independent positions can reference employees in multiple divisions.');
    }
};
