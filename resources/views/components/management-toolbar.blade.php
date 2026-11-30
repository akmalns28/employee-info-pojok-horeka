@props(['tableId', 'searchLabel' => 'Cari data'])

<div class="management-toolbar" data-table-toolbar="{{ $tableId }}" role="group" aria-label="Kontrol tabel">
    <input class="form-control form-control-sm management-search" type="search" data-table-search
        value="{{ request()->string('search') }}" aria-label="{{ $searchLabel }}" placeholder="{{ $searchLabel }}">
    @if ($slot->isNotEmpty())
        <div class="management-toolbar-filters">{{ $slot }}</div>
    @endif
    <select class="form-select form-select-sm management-mobile-sort" data-table-sort aria-label="Urutkan" hidden></select>
    <div class="management-toolbar-actions">
        <button type="button" class="btn btn-sm" data-table-export>Ekspor CSV</button>
        @isset($actions){{ $actions }}@endisset
    </div>
</div>
