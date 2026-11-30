@if (auth()->user()->can('karyawan.detail') || auth()->user()->can('karyawan.id card') || $isEmployeeAdmin)
    <x-management-actions>
        @can('karyawan.id card')
            <a class="dropdown-item" href="{{ route('karyawan.idCard', ['nama_lengkap' => $employee->slug_nama ?: $employee->uuid, 'employee' => $employee->uuid]) }}"
                target="_blank" rel="noopener">ID Card</a>
        @endcan
        @can('karyawan.detail')
            <button type="button" class="dropdown-item detail-button" data-nip="{{ $employee->nip }}">Detail</button>
        @endcan
        @if ($isEmployeeAdmin)
            <button type="button" class="dropdown-item edit-button" data-uuid="{{ $employee->uuid }}">Edit</button>
            <button type="button" class="dropdown-item text-danger delete-button" data-uuid="{{ $employee->uuid }}">Hapus</button>
        @endif
    </x-management-actions>
@endif
