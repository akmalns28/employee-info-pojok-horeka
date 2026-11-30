@extends('layouts.app')

@section('title', $permission->exists ? 'Edit Permission' : 'Tambah Permission')
@section('header', $permission->exists ? 'Edit Permission' : 'Tambah Permission')
@section('sub header', 'Role & Permission')

@section('header actions')
    <a href="{{ route('role.index') }}" class="btn btn-sm">Kembali</a>
@endsection

@section('content')
    @include('management.notices')

    <form class="card" method="POST" action="{{ $permission->exists ? route('permissions.update', $permission) : route('permissions.store') }}">
        @csrf
        @if ($permission->exists)
            @method('PUT')
        @endif
        <div class="card-body p-3">
            <div class="row g-3">
                <div class="col-md-6">
                    <label for="permission-name" class="form-label required">Nama permission</label>
                    <input id="permission-name" name="{{ $permission->exists ? 'name' : 'permissions[]' }}" class="form-control"
                        value="{{ $permission->exists ? old('name', $permission->name) : old('permissions.0') }}" maxlength="255"
                        @readonly($permission->exists && ($permission->roles()->exists() || $permission->users()->exists())) required>
                </div>
                <div class="col-md-6">
                    <label for="permission-group" class="form-label required">Modul</label>
                    <input id="permission-group" name="group_name" class="form-control" value="{{ old('group_name', $permission->group_name) }}"
                        maxlength="255" required>
                </div>
            </div>
        </div>
        <div class="card-footer text-end py-2"><button type="submit" class="btn btn-primary">Simpan</button></div>
    </form>
@endsection
