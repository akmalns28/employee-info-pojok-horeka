@php
    $existing = $record?->divisis->toBase()->keyBy('uuid') ?? collect();
    $rows = old('divisions_present')
        ? collect(old('divisions', []))->filter(fn ($row) => is_array($row))->map(fn ($row) => array_filter($row, 'is_scalar'))
        : $existing->values()->map->toArray();
    $nextIndex = (int) $rows->keys()->max() + 1;
    if (old('divisions_present')) {
        foreach ($existing->where('karyawans_exists', true)->except($rows->pluck('uuid')->filter()->all()) as $division) {
            $rows->put($nextIndex++, $division->toArray());
        }
    }
@endphp

<fieldset class="mt-4 pt-3 border-top" id="division-editor" data-next-index="{{ $nextIndex }}">
    <legend class="h4 float-none w-auto">Divisi</legend>
    <input type="hidden" name="divisions_present" value="1">
    @error('divisions') <p class="text-danger">{{ $message }}</p> @enderror
    <div class="division-grid division-headings px-2 mb-1 small text-secondary" data-division-headings aria-hidden="true"
        @if ($rows->isEmpty()) hidden @endif>
        <span>Kode</span>
        <span>Nama</span>
        <span>Status</span>
        <span>Aksi</span>
    </div>
    <div class="d-grid gap-2" data-division-rows>
        @foreach ($rows as $index => $row)
            @include('organization.division-row', ['referenced' => $existing->get($row['uuid'] ?? '')?->karyawans_exists])
        @endforeach
    </div>
    <button type="button" class="btn btn-sm mt-3" data-add-division>Tambah Divisi</button>
    <template data-division-template>
        @include('organization.division-row', ['index' => '__index__', 'row' => [], 'referenced' => false])
    </template>
</fieldset>

@push('scripts')
    <script>
        (() => {
            const editor = document.getElementById('division-editor');
            const rows = editor.querySelector('[data-division-rows]');
            const headings = editor.querySelector('[data-division-headings]');
            const add = editor.querySelector('[data-add-division]');
            const template = editor.querySelector('[data-division-template]');
            let nextIndex = Number(editor.dataset.nextIndex);

            add.addEventListener('click', () => {
                rows.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__index__', nextIndex++));
                headings.hidden = false;
                rows.lastElementChild.querySelector('input:not([type="hidden"])').focus();
            });
            rows.addEventListener('click', event => {
                const remove = event.target.closest('[data-remove-division]');
                if (remove) {
                    remove.closest('[data-division-row]').remove();
                    headings.hidden = rows.children.length === 0;
                    add.focus();
                }
            });
        })();
    </script>
@endpush
