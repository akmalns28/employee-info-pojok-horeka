@php
    $prefix = $editing ? 'edit_' : 'new_';
    $fields = [
        'nip' => ['NIP', 'text', 50, true],
        'email' => ['Email', 'email', 100, true],
        'nama_depan' => ['Nama Depan', 'text', 100, true],
        'nama_belakang' => ['Nama Belakang', 'text', 100, false],
        'no_hp' => ['No HP', 'tel', 20, ! $editing],
        'tempat_lahir' => ['Tempat Lahir', 'text', 100, false],
        'tgl_lahir' => ['Tanggal Lahir', 'date', null, false],
    ];
@endphp

<div class="row g-3">
    @include('karyawan.hierarchy-fields')

    @foreach ($fields as $field => [$label, $type, $maxLength, $required])
        <div class="col-sm-6">
            <label for="{{ $prefix.$field }}" @class(['form-label', 'required' => $required])>{{ $label }}</label>
            <input type="{{ $type }}" id="{{ $prefix.$field }}" name="{{ $field }}" class="form-control"
                value="{{ $editing ? '' : old($field) }}" @if ($maxLength) maxlength="{{ $maxLength }}" @endif
                @required($required)>
            <small class="text-danger" id="{{ $prefix.$field }}_error">
                @unless ($editing)
                    @error($field) {{ $message }} @enderror
                @endunless
            </small>
        </div>
    @endforeach

    <div class="col-sm-6">
        <label for="{{ $prefix }}jenis_kelamin" class="form-label">Jenis Kelamin</label>
        <select id="{{ $prefix }}jenis_kelamin" name="jenis_kelamin" class="form-select">
            <option value="">Pilih jenis kelamin</option>
            <option value="laki-laki" @selected(! $editing && old('jenis_kelamin') === 'laki-laki')>Laki-laki</option>
            <option value="perempuan" @selected(! $editing && old('jenis_kelamin') === 'perempuan')>Perempuan</option>
        </select>
        <small class="text-danger" id="{{ $prefix }}jenis_kelamin_error">
            @unless ($editing)
                @error('jenis_kelamin') {{ $message }} @enderror
            @endunless
        </small>
    </div>

    <div class="col-sm-4">
        <label for="{{ $prefix }}status" class="form-label">Status</label>
        <select id="{{ $prefix }}status" name="status" class="form-select">
            <option value="1" @selected($editing || (string) old('status', '1') === '1')>Aktif</option>
            <option value="0" @selected(! $editing && (string) old('status') === '0')>Nonaktif</option>
        </select>
        <small class="text-danger" id="{{ $prefix }}status_error">
            @unless ($editing)
                @error('status') {{ $message }} @enderror
            @endunless
        </small>
    </div>

    <div class="col-sm-8">
        <label for="{{ $prefix }}avatar" class="form-label">Foto</label>
        <input type="file" id="{{ $prefix }}avatar" name="avatar" class="form-control"
            accept="image/jpeg,image/png,image/webp">
        <small class="text-danger" id="{{ $prefix }}avatar_error">
            @unless ($editing)
                @error('avatar') {{ $message }} @enderror
            @endunless
        </small>
    </div>

    <div class="col-12">
        <label for="{{ $prefix }}alamat" class="form-label">Alamat</label>
        <textarea id="{{ $prefix }}alamat" name="alamat" rows="3" class="form-control">{{ $editing ? '' : old('alamat') }}</textarea>
        <small class="text-danger" id="{{ $prefix }}alamat_error">
            @unless ($editing)
                @error('alamat') {{ $message }} @enderror
            @endunless
        </small>
    </div>
</div>
