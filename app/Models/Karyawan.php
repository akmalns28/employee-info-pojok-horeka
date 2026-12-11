<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

class Karyawan extends Model
{
    use HasUuid;

    protected $fillable = ['uuid', 'user_uuid', 'uuid_posisi', 'divisi_uuid', 'avatar', 'nip', 'qr_code', 'nama_depan', 'nama_belakang', 'email', 'no_hp', 'jenis_kelamin', 'tempat_lahir', 'tgl_lahir', 'alamat', 'status'];

    public function save(array $options = [])
    {
        if ($this->exists) {
            return parent::save($options);
        }

        $this->uuid ??= (string) Str::uuid();
        $base = rtrim(substr(Str::slug($this->nama_lengkap), 0, 200), '-');
        $fallback = ($base ?: 'karyawan').'--'.$this->uuid;
        $this->slug_nama = $base !== '' && ! $this->newQuery()->where('slug_nama', $base)->exists()
            ? $base
            : $fallback;

        try {
            return $this->getConnection()->transaction(fn () => parent::save($options));
        } catch (UniqueConstraintViolationException $exception) {
            // A concurrent insert may claim the same base slug before this insert.
            if ($this->slug_nama !== $base || ! str_contains($exception->getPrevious()->getMessage(), 'slug_nama')) {
                throw $exception;
            }

            $this->slug_nama = $fallback;

            return parent::save($options);
        }
    }

    protected function namaLengkap(): Attribute
    {
        return Attribute::make(get: fn() => trim(($this->nama_depan ?? '') . ' ' . ($this->nama_belakang ?? '')));
    }

    public function idCardUrl(): string
    {
        return rtrim(config('app.url'), '/').route('karyawan.idCard', ['slug' => $this->slug_nama], absolute: false);
    }

    protected function casts(): array
    {
        return ['status' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_uuid', 'uuid');
    }

    public function divisi(): BelongsTo
    {
        return $this->belongsTo(Divisi::class, 'divisi_uuid', 'uuid');
    }

    public function posisi(): BelongsTo
    {
        return $this->belongsTo(Posisi::class, 'uuid_posisi', 'uuid');
    }
}
