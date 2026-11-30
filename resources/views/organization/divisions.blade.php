@php
    $linkedDivisions = $divisions->filter(fn ($division) => $division->posisis_count > 0)->pluck('uuid')->all();
    $divisionRows = array_values((array) old('divisions', $divisions->map(fn ($division) => $division->only([
        'uuid', 'kode_divisi', 'nama_divisi', 'is_active',
    ]))->all()));
@endphp

<fieldset class="mt-4" data-division-editor>
    <div class="d-flex justify-content-between align-items-center mb-2">
        <legend class="float-none w-auto mb-0">Divisi</legend>
        <button type="button" class="btn btn-sm" data-add-division>Tambah Divisi</button>
    </div>
    <div class="d-grid gap-2" data-division-rows>
        @foreach ($divisionRows as $index => $values)
            @include('organization.division-row', ['values' => (array) $values, 'locked' => in_array($values['uuid'] ?? '', $linkedDivisions, true)])
        @endforeach
    </div>
    <div data-division-removals>
        @foreach ((array) old('remove_divisions', []) as $uuid)
            @if (is_string($uuid))
                <input type="hidden" name="remove_divisions[]" value="{{ $uuid }}">
            @endif
        @endforeach
    </div>
    <template data-division-template>
        @include('organization.division-row', ['index' => '__INDEX__', 'values' => [], 'locked' => false])
    </template>
</fieldset>
