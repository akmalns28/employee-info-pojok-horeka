<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Posisi extends Model
{
    use HasFactory, HasUuid;

    protected $fillable = [
        'uuid',
        'nama_posisi',
        'kode_posisi',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function karyawans(): HasMany
    {
        return $this->hasMany(
            Karyawan::class,
            'uuid_posisi',
            'uuid'
        );
    }
}
