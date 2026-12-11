<div class="division-grid border rounded p-2" data-division-row>
    @if (! empty($row['uuid']))
        <input type="hidden" name="divisions[{{ $index }}][uuid]" value="{{ $row['uuid'] }}">
    @endif
    <div>
        <label class="visually-hidden" for="division-code-{{ $index }}">Kode divisi</label>
        <input id="division-code-{{ $index }}" name="divisions[{{ $index }}][kode_divisi]"
            class="form-control form-control-sm @error('divisions.'.$index.'.kode_divisi') is-invalid @enderror"
            value="{{ $row['kode_divisi'] ?? '' }}" placeholder="Kode divisi" maxlength="20" required>
        @error('divisions.'.$index.'.kode_divisi') <div class="invalid-feedback">{{ $message }}</div> @enderror
    </div>
    <div>
        <label class="visually-hidden" for="division-name-{{ $index }}">Nama divisi</label>
        <input id="division-name-{{ $index }}" name="divisions[{{ $index }}][nama_divisi]"
            class="form-control form-control-sm @error('divisions.'.$index.'.nama_divisi') is-invalid @enderror"
            value="{{ $row['nama_divisi'] ?? '' }}" placeholder="Nama divisi" maxlength="100" required>
        @error('divisions.'.$index.'.nama_divisi') <div class="invalid-feedback">{{ $message }}</div> @enderror
        @error('divisions.'.$index.'.uuid') <div class="text-danger small">{{ $message }}</div> @enderror
    </div>
    <div>
        <label class="visually-hidden" for="division-status-{{ $index }}">Status divisi</label>
        <select id="division-status-{{ $index }}" name="divisions[{{ $index }}][is_active]" class="form-select form-select-sm">
            <option value="1" @selected((bool) ($row['is_active'] ?? true))>Aktif</option>
            <option value="0" @selected(! (bool) ($row['is_active'] ?? true))>Nonaktif</option>
        </select>
        @error('divisions.'.$index.'.is_active') <div class="text-danger small">{{ $message }}</div> @enderror
    </div>
    <div>
        <button type="button" class="btn btn-sm btn-outline-danger w-100" data-remove-division @disabled($referenced)>
            {{ $referenced ? 'Digunakan' : 'Hapus' }}
        </button>
    </div>
</div>
