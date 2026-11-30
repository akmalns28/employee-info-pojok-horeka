@extends('layouts.app')

@php($departmentTable = $resource === 'departemen')
@php($title = $departmentTable ? 'Departemen & Divisi' : $label)
@php($tableId = $resource.'-table')
@php($source = $departmentTable ? 'departemen.getAllDepartemen' : 'posisi.getAllPosisi')

@section('title', $title)
@section('header', $title)
@section('sub header', 'Data Master')

@section('content')
    @include('management.notices')

    <div class="card management-card">
        <x-management-toolbar :table-id="$tableId" :search-label="$departmentTable ? 'Cari departemen atau divisi' : 'Cari posisi'">
            @if ($parent)
                <select class="form-select form-select-sm" name="{{ $parent['field'] }}" data-table-filter aria-label="{{ $parent['label'] }}">
                    <option value="">Semua {{ $parent['label'] }}</option>
                    @foreach ($parents as $option)
                        <option value="{{ $option->uuid }}" @selected(request($parent['field']) === $option->uuid)>
                            {{ $option->departemen->departemen }} / {{ $option->{$parent['name']} }}
                        </option>
                    @endforeach
                </select>
            @endif
            @if ($departmentTable && request()->filled('uuid'))
                <input type="hidden" name="uuid" value="{{ request()->string('uuid') }}" data-table-filter>
                <a class="btn btn-sm" href="{{ route('departemen.index') }}">Semua Departemen</a>
            @endif
            <select name="status" class="form-select form-select-sm" data-table-filter aria-label="Status">
                <option value="">Semua status</option>
                <option value="1" @selected(request('status') === '1')>Aktif</option>
                <option value="0" @selected(request('status') === '0')>Nonaktif</option>
            </select>
            <x-slot:actions>
                @if ($departmentTable)
                    <a class="btn btn-sm btn-primary" href="{{ route('departemen.create') }}">Tambah Departemen</a>
                @else
                    <button class="btn btn-sm btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#modal-tambah">Tambah {{ $label }}</button>
                @endif
            </x-slot:actions>
        </x-management-toolbar>
        <table id="{{ $tableId }}" class="table table-sm table-vcenter management-table" data-management-table
            data-source="{{ route($source) }}" data-filename="{{ $resource }}"
            data-page="{{ $records->currentPage() }}" data-page-length="{{ $records->perPage() }}">
            <thead>
                <tr>
                    <th scope="col" data-column="{{ $codeField }}">Kode</th>
                    <th scope="col" data-column="{{ $nameField }}" data-default-order="asc">Nama</th>
                    @if ($parent)
                        <th scope="col" data-column="parent_name">{{ $parent['label'] }}</th>
                    @endif
                    @if ($departmentTable)
                        <th scope="col" data-column="division_names" data-no-order>Divisi</th>
                    @endif
                    <th scope="col" data-column="status" data-no-search>Status</th>
                    <th scope="col" data-column="action" data-no-order data-no-search>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($records as $record)
                    <tr>
                        <td>{{ $record->{$codeField} }}</td>
                        <td>{{ $record->{$nameField} }}</td>
                        @if ($parent)
                            <td>{{ $record->{$parent['relation']}->{$parent['name']} }}</td>
                        @endif
                        @if ($departmentTable)
                            <td>{{ $record->divisis->pluck('nama_divisi')->implode(', ') }}</td>
                        @endif
                        <td>{{ $record->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                        <td>@include('organization.actions')</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <noscript>{{ $records->links() }}</noscript>
    </div>
@endsection

@unless ($departmentTable)
    @push('modal')
        <div class="modal modal-blur fade" id="modal-tambah" tabindex="-1" aria-labelledby="organization-modal-title"
            aria-hidden="true" @if ($errors->any() && old('_create_organization')) data-open-on-error @endif>
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title" id="organization-modal-title">Tambah {{ $label }}</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    @include('organization.form', ['record' => null])
                </div>
            </div>
        </div>
    @endpush
@endunless
