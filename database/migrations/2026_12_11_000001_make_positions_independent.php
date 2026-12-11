<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('karyawans', function (Blueprint $table) {
            $table->dropForeign(DB::getDriverName() === 'sqlite'
                ? ['uuid_posisi', 'divisi_uuid']
                : 'employees_position_division_foreign');
            $table->dropIndex('employees_position_division_index');
            $table->foreign('uuid_posisi')->references('uuid')->on('posisis')->cascadeOnUpdate()->restrictOnDelete();
        });

        // Keep all position UUIDs and employee assignments, including previously scoped copies.
        foreach (DB::table('posisis')->select('id', 'kode_posisi')->lazyById() as $position) {
            $code = mb_strtoupper($position->kode_posisi);
            if (! DB::table('posisis')->where('id', '<', $position->id)->whereRaw('UPPER(kode_posisi) = ?', [$code])->exists()) {
                continue;
            }

            $suffix = '-'.$position->id;
            $candidate = mb_substr($code, 0, 20 - strlen($suffix)).$suffix;
            for ($number = 2; DB::table('posisis')->whereRaw('UPPER(kode_posisi) = ?', [$candidate])->exists(); $number++) {
                $suffix = '-'.$position->id.'-'.$number;
                $candidate = mb_substr($code, 0, max(0, 20 - strlen($suffix))).$suffix;
            }
            DB::table('posisis')->where('id', $position->id)->update(['kode_posisi' => $candidate]);
        }

        Schema::table('posisis', function (Blueprint $table) {
            $table->dropForeign(['divisi_uuid']);
            $table->dropUnique(['divisi_uuid', 'kode_posisi']);
            $table->dropUnique(['uuid', 'divisi_uuid']);
            $table->dropColumn('divisi_uuid');
            $table->unique('kode_posisi');
        });
    }

    public function down(): void
    {
        throw new LogicException('Independent positions can be assigned across divisions.');
    }
};
