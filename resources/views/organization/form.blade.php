<form method="POST" @class(['modal-content' => ! $record])
    action="{{ $record ? route($resource.'.update', $record->uuid) : route($resource.'.store') }}">
    @csrf
    @if ($record)
        @method('PUT')
    @else
        <div class="modal-header">
            <h2 class="modal-title" id="organization-modal-title">
                {{ $resource === 'departemen' ? 'Tambah Departemen' : 'Tambah Posisi' }}
            </h2>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
        </div>
    @endif
    <div class="{{ $record ? 'card-body' : 'modal-body' }}">
        <div class="row g-3">
            <div class="col-sm-3">
                <label for="organization-code" class="form-label required">Kode</label>
                <input id="organization-code" name="{{ $codeField }}" class="form-control @error($codeField) is-invalid @enderror"
                    value="{{ old($codeField, $record?->{$codeField}) }}" maxlength="20" required>
                @error($codeField) <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-sm-6">
                <label for="organization-name" class="form-label required">Nama</label>
                <input id="organization-name" name="{{ $nameField }}" class="form-control @error($nameField) is-invalid @enderror"
                    value="{{ old($nameField, $record?->{$nameField}) }}" maxlength="100" required>
                @error($nameField) <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-sm-3">
                <label for="organization-status" class="form-label">Status</label>
                <select id="organization-status" name="is_active" class="form-select @error('is_active') is-invalid @enderror">
                    <option value="1" @selected((bool) old('is_active', $record?->is_active ?? true))>Aktif</option>
                    <option value="0" @selected(! (bool) old('is_active', $record?->is_active ?? true))>Nonaktif</option>
                </select>
                @error('is_active') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>
        @if ($resource === 'departemen')
            @include('organization.divisions')
        @endif
    </div>
    <div class="{{ $record ? 'card-footer text-end' : 'modal-footer' }}">
        <button class="btn btn-primary">Simpan</button>
    </div>
</form>
