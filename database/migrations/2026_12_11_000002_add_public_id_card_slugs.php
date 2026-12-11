<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('karyawans', function (Blueprint $table) {
            $table->string('slug_nama')->nullable()->unique();
        });

        DB::transaction(function () {
            foreach (DB::table('karyawans')->whereNull('slug_nama')->lazyById() as $employee) {
                $base = rtrim(substr(Str::slug($employee->nama_depan.' '.$employee->nama_belakang), 0, 200), '-');
                $slug = $base;
                if ($base === '' || DB::table('karyawans')->where('slug_nama', $base)->exists()) {
                    $slug = ($base ?: 'karyawan').'--'.$employee->uuid;
                }

                DB::table('karyawans')->where('id', $employee->id)->update(['slug_nama' => $slug]);
            }
        });

        Schema::table('karyawans', function (Blueprint $table) {
            $table->string('slug_nama')->change();
        });
    }

    public function down(): void
    {
        Schema::table('karyawans', function (Blueprint $table) {
            $table->dropUnique(['slug_nama']);
            $table->dropColumn('slug_nama');
        });
    }
};
