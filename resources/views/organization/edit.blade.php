@extends('layouts.app')

@php($formTitle = ($record->exists ? 'Edit ' : 'Tambah ').($resource === 'departemen' ? 'Departemen & Divisi' : $label))

@section('title', $formTitle)
@section('header', $formTitle)
@section('sub header', 'Data Master')

@section('header actions')
    <a href="{{ route($resource.'.index') }}" class="btn">Kembali</a>
@endsection

@section('content')
    @include('management.notices')
    <div class="card management-form">
        @include('organization.form')
    </div>
@endsection
