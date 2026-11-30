<div class="border rounded p-2" data-division-row>
    @if (!empty($values['uuid']))
        <input type="hidden" name="divisions[{{ $index }}][uuid]" value="{{ $values['uuid'] }}" data-division-uuid>
    @endif
    <div class="row g-2 align-items-end">
        <div class="col-5 col-sm-3">
            <label class="form-label" for="division-code-{{ $index }}">Kode</label>
            <input id="division-code-{{ $index }}" class="form-control form-control-sm" name="divisions[{{ $index }}][kode_divisi]"
                value="{{ $values['kode_divisi'] ?? '' }}" maxlength="20" required>
        </div>
        <div class="col-7 col-sm">
            <label class="form-label" for="division-name-{{ $index }}">Nama Divisi</label>
            <input id="division-name-{{ $index }}" class="form-control form-control-sm" name="divisions[{{ $index }}][nama_divisi]"
                value="{{ $values['nama_divisi'] ?? '' }}" maxlength="100" required>
        </div>
        <div class="col-6 col-sm-2">
            <label class="form-label" for="division-status-{{ $index }}">Status</label>
            <select id="division-status-{{ $index }}" class="form-select form-select-sm" name="divisions[{{ $index }}][is_active]">
                <option value="1" @selected((bool) ($values['is_active'] ?? true))>Aktif</option>
                <option value="0" @selected(!(bool) ($values['is_active'] ?? true))>Nonaktif</option>
            </select>
        </div>
        <div class="col-auto">
            <button class="btn btn-sm btn-outline-danger" type="button" data-remove-division @disabled($locked)>Hapus</button>
        </div>
    </div>
</div>
