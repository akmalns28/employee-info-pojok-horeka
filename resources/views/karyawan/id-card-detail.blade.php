@extends('layouts.app')

@section('title', 'Detail ID Card')
@section('header', 'Detail ID Card')

@section('header actions')
    @can('dashboard.view')
        <a href="{{ route('dashboard') }}" class="btn">Kembali ke Dashboard</a>
    @elsecan('karyawan.view')
        <a href="{{ route('karyawan.index') }}" class="btn">Kembali ke Karyawan</a>
    @else
        <a href="{{ $publicUrl }}" class="btn">Kembali ke ID Card Publik</a>
    @endcan
    <button type="button" id="download-pdf-button" class="btn btn-primary">Download PDF</button>
    <a href="{{ $qrDownloadUrl }}" class="btn">Download QR</a>
    <form action="{{ route('logout') }}" method="POST" class="m-0">
        @csrf
        <button type="submit" class="btn btn-outline-danger">Logout</button>
    </form>
@endsection

@section('content')
    @include('karyawan.id-card-content')
    <p id="id-card-download-error" class="text-danger text-center mt-3" role="alert" hidden></p>
@endsection

@push('scripts')
    @include('karyawan.id-card-download')
@endpush
