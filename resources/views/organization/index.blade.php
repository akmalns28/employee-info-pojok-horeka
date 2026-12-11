@extends('layouts.app')

@section('title', $label)
@section('header', $label)
@section('sub header', 'Data Master')

@section('content')
    @foreach (['success', 'error'] as $notice)
        @if (session($notice))
            <div class="alert alert-{{ $notice === 'error' ? 'danger' : 'success' }}" role="alert">
                {{ session($notice) }}
            </div>
        @endif
    @endforeach

    <div class="card">
        <form method="GET" action="{{ route($resource.'.index') }}" id="organization-filters"
            class="card-body d-flex flex-wrap align-items-center gap-2 py-2">
            <div class="flex-grow-1">
                <label for="search" class="visually-hidden">Cari {{ $label }}</label>
                <input id="search" name="search" type="search" class="form-control form-control-sm"
                    value="{{ request()->string('search') }}" placeholder="Cari {{ $label }}">
            </div>
            <div>
                <label for="status" class="visually-hidden">Status</label>
                <select id="status" name="status" class="form-select form-select-sm">
                    <option value="">Semua status</option>
                    <option value="1" @selected(request('status') === '1')>Aktif</option>
                    <option value="0" @selected(request('status') === '0')>Nonaktif</option>
                </select>
            </div>
            <div>
                <label for="per_page" class="visually-hidden">Per halaman</label>
                <select id="per_page" name="per_page" class="form-select form-select-sm">
                    @foreach ([10, 25, 50, 100] as $size)
                        <option value="{{ $size }}" @selected($records->perPage() === $size)>{{ $size }} / halaman</option>
                    @endforeach
                </select>
            </div>
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modal-tambah">
                {{ $resource === 'departemen' ? 'Tambah Departemen' : 'Tambah Posisi' }}
            </button>
        </form>
        <div id="organization-results">
            <div class="table-responsive">
                <table class="table table-vcenter card-table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama</th>
                            @if ($resource === 'departemen')
                                <th>Divisi</th>
                            @endif
                            <th>Status</th>
                            <th class="w-1">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($records as $record)
                            <tr>
                                <td>{{ $record->{$codeField} }}</td>
                                <td>{{ $record->{$nameField} }}</td>
                                @if ($resource === 'departemen')
                                    <td>
                                        @forelse ($record->divisis as $division)
                                            <span @class(['badge', 'bg-secondary-lt' => ! $division->is_active, 'bg-blue-lt' => $division->is_active])>
                                                {{ $division->nama_divisi }}
                                            </span>
                                        @empty
                                            <span class="text-secondary">&mdash;</span>
                                        @endforelse
                                    </td>
                                @endif
                                <td><span @class(['badge', 'bg-green-lt' => $record->is_active, 'bg-secondary-lt' => ! $record->is_active])>{{ $record->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                                <td>
                                    <div class="btn-list flex-nowrap">
                                        <a href="{{ route($resource.'.edit', $record->uuid) }}" class="btn btn-sm">Edit</a>
                                        <form action="{{ route($resource.'.destroy', $record->uuid) }}" method="POST"
                                            onsubmit="return confirm('Hapus data ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" @disabled($record->{$childCount})>Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $resource === 'departemen' ? 5 : 4 }}" class="text-center text-secondary py-4">Data tidak ditemukan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($records->hasPages())
                <div class="card-footer">{{ $records->links() }}</div>
            @endif
        </div>
    </div>
@endsection

@push('modal')
    <div class="modal modal-blur fade" id="modal-tambah" tabindex="-1" aria-labelledby="organization-modal-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            @include('organization.form', ['record' => null])
        </div>
    </div>
@endpush

@if ($errors->any())
    @push('scripts')
        <script>
            window.addEventListener('load', () => document.querySelector('[data-bs-target="#modal-tambah"]')?.click());
        </script>
    @endpush
@endif

@push('scripts')
    <script>
        (() => {
            const form = document.getElementById('organization-filters');
            const results = document.getElementById('organization-results');
            let timer;
            let pending;

            async function applyFilters() {
                clearTimeout(timer);
                pending?.abort();
                pending = new AbortController();
                const url = new URL(form.action);
                url.search = new URLSearchParams(new FormData(form)).toString();
                try {
                    const response = await fetch(url, {signal: pending.signal});
                    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                    const updated = page.getElementById(results.id);
                    if (!response.ok || !updated) {
                        window.location.assign(url);
                        return;
                    }
                    results.innerHTML = updated.innerHTML;
                    history.replaceState(null, '', url);
                } catch (error) {
                    if (error.name !== 'AbortError') window.location.assign(url);
                }
            }

            form.addEventListener('submit', event => {
                event.preventDefault();
                applyFilters();
            });
            form.addEventListener('change', event => {
                if (event.target.matches('select')) applyFilters();
            });
            form.elements.search.addEventListener('input', () => {
                clearTimeout(timer);
                timer = setTimeout(applyFilters, 350);
            });
        })();
    </script>
@endpush
