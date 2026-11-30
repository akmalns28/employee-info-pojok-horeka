@extends('layouts.app')

@section('title', 'Role & Permission')
@section('header', 'Role & Permission')
@section('sub header', 'Data Master')

@section('content')
    @include('management.notices')

    <div class="card management-card">
        <x-management-toolbar table-id="roles-table" search-label="Cari role">
            <x-slot:actions>
                <a class="btn btn-sm btn-primary" href="{{ route('role.create') }}">Tambah Role</a>
            </x-slot:actions>
        </x-management-toolbar>
        <table id="roles-table" class="table table-sm table-vcenter management-table" data-management-table
            data-source="{{ route('role.getAllRole') }}" data-filename="roles">
            <thead>
                <tr>
                    <th scope="col" data-column="name">Role</th>
                    <th scope="col" data-column="permissions_count" data-no-search>Jumlah Izin</th>
                    <th scope="col" data-column="action" data-no-order data-no-search>Aksi</th>
                </tr>
            </thead>
        </table>
    </div>
@endsection
