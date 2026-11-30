@extends('layouts.app')

@php($title = $protected ? 'Lihat Role' : ($role->exists ? 'Edit Role' : 'Tambah Role'))

@section('title', $title)
@section('header', $title)
@section('sub header', 'Role & Permission')

@section('header actions')
    <a href="{{ route('role.index') }}" class="btn btn-sm">Kembali</a>
@endsection

@section('content')
    @include('management.notices')

    <form class="card management-form" method="POST" action="{{ $role->exists ? route('role.update', $role) : route('role.store') }}"
        data-permission-editor>
        @csrf
        @if ($role->exists)
            @method('PUT')
        @endif
        <div class="card-body p-3">
            <div class="mb-3">
                <label for="role-name" class="form-label required">Nama role</label>
                <input id="role-name" class="form-control form-control-sm role-name" name="name" value="{{ old('name', $role->name) }}"
                    maxlength="100" required @readonly($protected)>
            </div>

            @php($selection = old('permissions_present') ? (array) old('permissions', []) : $assigned)
            <input type="hidden" name="permissions_present" value="1">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                <h3 class="mb-0">Izin per modul</h3>
                @unless ($protected)
                    <label class="form-check mb-0">
                        <input type="checkbox" class="form-check-input" data-permission-global>
                        <span class="form-check-label">Pilih semua izin</span>
                    </label>
                @endunless
            </div>
            <div class="permission-grid">
                @foreach ($groups as $module => $permissions)
                    <fieldset class="permission-module border rounded px-2 pb-2" data-permission-module @disabled($protected)>
                        <legend class="float-none w-auto px-1 mb-1 fs-4">{{ Str::headline($module ?: 'Lainnya') }}</legend>
                        @unless ($protected)
                            <label class="form-check mb-2">
                                <input type="checkbox" class="form-check-input" data-permission-all>
                                <span class="form-check-label fw-medium">Pilih semua</span>
                            </label>
                        @endunless
                        @foreach ($permissions as $permission)
                            <label class="form-check mb-1" title="{{ $permission->name }}">
                                <input type="checkbox" class="form-check-input" name="permissions[]"
                                    value="{{ $permission->name }}" @checked(in_array($permission->name, $selection, true))>
                                <span class="form-check-label">{{ Str::headline(Str::after($permission->name, '.')) }}</span>
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach
            </div>
        </div>
        @unless ($protected)
            <div class="card-footer text-end py-2"><button type="submit" class="btn btn-sm btn-primary">Simpan</button></div>
        @endunless
    </form>
@endsection
