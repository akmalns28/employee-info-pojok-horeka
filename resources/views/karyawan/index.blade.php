@extends('layouts.app')

@section('title', 'Karyawan')
@section('header', 'Karyawan')
@section('sub header', 'Data Master')

@php
    $canExportQr =
        auth()->user()->can('karyawan.detail') &&
        ($isEmployeeAdmin ||
            auth()
                ->user()
                ->getAllPermissions()
                ->contains(fn($permission) => str_contains($permission->name, 'export qr code')));
    $canSelect = $isEmployeeAdmin || $canExportQr;
@endphp

@section('content')
    @include('management.notices')
    @if ($canExportQr)
        <form action="{{ route('karyawan.exportQrCode') }}" method="POST" target="_blank" id="exportQrCodeForm">
            @csrf
            <input type="hidden" name="selected_nips" id="selected_nips">
        </form>
    @endif

    <div class="card management-card">
        <x-management-toolbar table-id="employees-table" search-label="Cari NIP, nama, email, atau telepon">
            <select name="departemen_uuid" data-table-filter class="form-select form-select-sm" aria-label="Departemen">
                <option value="">Semua departemen</option>
                @foreach ($departemen as $item)
                    <option value="{{ $item->uuid }}" @selected(request('departemen_uuid') === $item->uuid)>{{ $item->departemen }}</option>
                @endforeach
            </select>
            <select name="divisi_uuid" data-table-filter class="form-select form-select-sm" aria-label="Divisi">
                <option value="">Semua divisi</option>
                @foreach ($divisi as $item)
                    <option value="{{ $item->uuid }}" @selected(request('divisi_uuid') === $item->uuid)>
                        {{ $item->departemen->departemen }} / {{ $item->nama_divisi }}
                    </option>
                @endforeach
            </select>
            <select name="uuid_posisi" data-table-filter class="form-select form-select-sm" aria-label="Posisi">

                <option value="">Semua posisi</option>

                @foreach ($posisi as $item)
                    <option value="{{ $item->uuid }}" @selected(request('uuid_posisi') === $item->uuid)>
                        {{ $item->kode_posisi }} - {{ $item->nama_posisi }}
                    </option>
                @endforeach

            </select>
            <select name="status" data-table-filter class="form-select form-select-sm" aria-label="Status">
                <option value="">Semua status</option>
                <option value="1" @selected(request('status') === '1')>Aktif</option>
                <option value="0" @selected(request('status') === '0')>Nonaktif</option>
            </select>
            <x-slot:actions>
                @if ($canSelect)
                    <div class="dropdown">
                        <button type="button" class="btn btn-sm dropdown-toggle" data-bs-toggle="dropdown">
                            Tindakan <span class="badge bg-secondary-lt ms-1" id="selected-count"
                                aria-label="Jumlah terpilih" aria-live="polite">0</span>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end">
                            <button type="button" class="dropdown-item" id="select-all-visible">Pilih semua di
                                halaman</button>
                            <button type="button" class="dropdown-item" id="clear-selected">Kosongkan pilihan</button>
                            @if ($canExportQr)
                                <button type="submit" form="exportQrCodeForm" class="dropdown-item" id="export-selected"
                                    disabled>Ekspor QR</button>
                            @endif
                            @if ($isEmployeeAdmin)
                                <button type="button" class="dropdown-item text-danger" id="delete-selected" disabled>Hapus
                                    terpilih</button>
                                <div class="dropdown-divider"></div>
                                <button type="button" class="dropdown-item" data-bs-toggle="modal"
                                    data-bs-target="#modal-import">Impor Excel</button>
                            @endif
                        </div>
                    </div>
                @endif
                @if ($isEmployeeAdmin)
                    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal"
                        data-bs-target="#modal-tambah">Tambah Karyawan</button>
                @endif
            </x-slot:actions>
        </x-management-toolbar>
        <table id="employees-table" class="table table-sm table-vcenter management-table" data-management-table
            data-source="{{ route('karyawan.getAllKaryawan') }}" data-filename="karyawan"
            data-page="{{ $karyawans->currentPage() }}" data-page-length="{{ $karyawans->perPage() }}">
            <thead>
                <tr>
                    @if ($canSelect)
                        <th scope="col" class="w-1" data-column="selection" data-no-order data-no-search>Pilih</th>
                    @endif
                    <th scope="col" data-column="nip">NIP</th>
                    <th scope="col" data-column="full_name" data-default-order="asc">Nama</th>
                    <th scope="col" data-column="email">Email</th>
                    <th scope="col" data-column="department_name">Departemen</th>
                    <th scope="col" data-column="division_name">Divisi</th>
                    <th scope="col" data-column="position_name">Posisi</th>
                    <th scope="col" data-column="active_status" data-no-search>Status</th>
                    <th scope="col" data-column="action" data-no-order data-no-search>Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($karyawans as $employee)
                    <tr>
                        @if ($canSelect)
                            <td>@include('karyawan.selection')</td>
                        @endif
                        <td>{{ $employee->nip }}</td>
                        <td>{{ $employee->nama_lengkap }}</td>
                        <td>{{ $employee->email }}</td>
                        <td>{{ $employee->divisi->departemen->departemen }}</td>
                        <td>{{ $employee->divisi->nama_divisi }}</td>
                        <td>{{ $employee->posisi->nama_posisi }}</td>
                        <td>{{ $employee->status ? 'Aktif' : 'Nonaktif' }}</td>
                        <td>@include('karyawan.actions')</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <noscript>{{ $karyawans->links() }}</noscript>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('management:table-ready', ({
            detail: {
                element,
                table
            }
        }) => {
            if (element.id !== 'employees-table') return;
            const $ = window.jQuery;
            const selected = new Map();
            const checkboxes = () => element.querySelectorAll('.karyawan-checkbox');

            function syncSelection() {
                checkboxes().forEach(input => {
                    input.checked = selected.has(input.dataset.uuid);
                });
                $('#selected-count').text(selected.size);
                $('#selected_nips').val(JSON.stringify([...selected.values()]));
                $('#delete-selected, #export-selected').prop('disabled', selected.size === 0);
            }

            element.addEventListener('change', event => {
                const input = event.target;
                if (!input.matches('.karyawan-checkbox')) return;
                if (input.checked) selected.set(input.dataset.uuid, input.value);
                else selected.delete(input.dataset.uuid);
                syncSelection();
            });
            $('#select-all-visible').on('click', () => {
                checkboxes().forEach(input => selected.set(input.dataset.uuid, input.value));
                syncSelection();
            });
            $('#clear-selected').on('click', () => {
                selected.clear();
                syncSelection();
            });
            $('#exportQrCodeForm').on('submit', event => {
                if (!selected.size) event.preventDefault();
            });

            $('#delete-selected').on('click', async () => {
                if (!selected.size) return;
                const result = await Swal.fire({
                    title: 'Hapus karyawan terpilih?',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Hapus',
                    cancelButtonText: 'Batal'
                });
                if (!result.isConfirmed) return;
                $.ajax({
                    url: @json(route('karyawan.bulkDestroy')),
                    type: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')
                            .content
                    },
                    data: {
                        uuids: [...selected.keys()]
                    },
                    success: response => {
                        selected.clear();
                        table.ajax.reload();
                        showSuccessToast(response.message,
                            '/assets/static/icon/success.svg');
                    },
                    error: xhr => showErrorToast(xhr.responseJSON?.message ??
                        'Gagal menghapus data karyawan', '/assets/static/icon/error.svg')
                });
            });
            table.on('draw', syncSelection);
            syncSelection();
        });
    </script>

    <script>
        const showUrlTemplate = @json(route('karyawan.show', ':nip'));
        const editUrlTemplate = @json(route('karyawan.edit', ':uuid'));
        const updateUrlTemplate = @json(route('karyawan.update', ':uuid'));
        const destroyUrlTemplate = @json(route('karyawan.destroy', ':uuid'));

        const employeeDepartments = @js($departemen);
        const employeeDivisions = @js($divisi);
        const employeePositions = @js($posisi);

        function setupEmployeeHierarchy(form, current = {}, preserveExisting = false) {
            const department = form.elements.departemen_uuid;
            const division = form.elements.divisi_uuid;
            const position = form.elements.uuid_posisi;

            function populate(select, items, labelKey, value, placeholder) {
                select.replaceChildren(new Option(placeholder, ''));

                items.forEach(item => select.add(new Option(
                    item[labelKey] + (item.is_active ? '' : ' (Nonaktif)'),
                    item.uuid
                )));

                select.value = value ?? '';

                if (select.selectedIndex === -1) {
                    select.selectedIndex = 0;
                }
            }

            function populatePositions(value = '') {
                populate(
                    position,
                    employeePositions.filter(item =>
                        item.is_active ||
                        (preserveExisting && item.uuid === current.uuid_posisi)
                    ),
                    'nama_posisi',
                    value,
                    'Pilih Posisi'
                );
            }

            function populateDivisions(value = '') {
                const activeDepartment = employeeDepartments.some(item =>
                    item.uuid === department.value && item.is_active
                );

                populate(
                    division,
                    employeeDivisions.filter(item =>
                        item.uuid_departemen === department.value &&
                        (
                            (activeDepartment && item.is_active) ||
                            (preserveExisting && item.uuid === current.divisi_uuid)
                        )
                    ),
                    'nama_divisi',
                    value,
                    'Pilih Divisi'
                );
            }

            populate(
                department,
                employeeDepartments.filter(item =>
                    item.is_active ||
                    (preserveExisting && item.uuid === current.departemen_uuid)
                ),
                'departemen',
                current.departemen_uuid,
                'Pilih Departemen'
            );

            populateDivisions(current.divisi_uuid);
            populatePositions(current.uuid_posisi);

            department.onchange = () => populateDivisions();
            division.onchange = null;
        }

        document.addEventListener('management:table-ready', ({
            detail: {
                element,
                table
            }
        }) => {
            if (element.id !== 'employees-table') return;
            const $ = window.jQuery;
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                }
            });
            const modal = id => window.tabler.Modal.getOrCreateInstance(document.getElementById(id));
            const createForm = document.getElementById('newEmployeeForm');
            if (createForm) {
                setupEmployeeHierarchy(createForm, Object.fromEntries(
                    ['departemen_uuid', 'divisi_uuid', 'uuid_posisi'].map(name => [name, createForm
                        .elements[name].dataset.selection
                    ])
                ));
            }

            $(document).on('click', '.detail-button', function() {
                let nip = $(this).data('nip'),
                    url = showUrlTemplate.replace(':nip', nip);
                $.ajax({
                    url: url,
                    type: 'GET',
                    beforeSend: function() {
                        $('#detail_nama_lengkap').text('Loading...');
                        modal('modal-detail').show();
                    },
                    success: function(res) {
                        let namaLengkap = `${res.nama_depan??''} ${res.nama_belakang??''}`
                            .trim();
                        $('#detail_avatar').css('background-image', `url('${res.avatar}')`);
                        $('#detail_qr_code').attr('src', res.qr_code ||
                            '{{ asset('assets/static/avatars/default.jpg') }}');
                        $('#detail_nama_lengkap').text(namaLengkap || '-');
                        $('#detail_departemen').text(res.departemen || '-');
                        $('#detail_divisi').text(res.divisi || '-');
                        $('#detail_posisi').text(res.posisi || '-');
                        $('#detail_status_badge').html(res.status == 1 ?
                            '<span class="badge bg-success-lt">Aktif</span>' :
                            '<span class="badge bg-danger-lt">Nonaktif</span>');
                        let tglLahir = res.tgl_lahir || '-';
                        if (tglLahir !== '-') {
                            let date = new Date(tglLahir);
                            tglLahir = date.toLocaleDateString('id-ID', {
                                day: '2-digit',
                                month: 'long',
                                year: 'numeric'
                            });
                        }
                        $('#detail_nip').text(res.nip || '-');
                        $('#detail_email').text(res.email || '-');
                        $('#detail_no_hp').text(res.no_hp || '-');
                        $('#detail_jenis_kelamin').text(res.jenis_kelamin || '-');
                        $('#detail_tempat_lahir').text(res.tempat_lahir || '-');
                        $('#detail_tgl_lahir').text(tglLahir);
                        $('#detail_alamat').text(res.alamat || '-');
                    },
                    error: function() {
                        modal('modal-detail').hide();
                        showErrorToast("Gagal mengambil detail karyawan",
                            `${window.location.origin}/assets/static/icon/error.svg`);
                    }
                });
            });

            $(document).on('click', '.edit-button', function() {
                let uuid = $(this).data('uuid'),
                    url = editUrlTemplate.replace(':uuid', uuid);
                $('.is-invalid').removeClass('is-invalid');
                $('#editForm .text-danger').text('');
                $('#edit_avatar').val('');
                $.ajax({
                    url: url,
                    type: 'GET',
                    success: function(res) {
                        $('#edit_uuid').val(res.uuid ?? '');
                        $('#edit_nama_depan').val(res.nama_depan ?? '');
                        $('#edit_nama_belakang').val(res.nama_belakang ?? '');
                        $('#edit_email').val(res.email ?? '');
                        $('#edit_nip').val(res.nip ?? '');
                        $('#edit_no_hp').val(res.no_hp ?? '');
                        $('#edit_jenis_kelamin').val(res.jenis_kelamin ?? '');
                        $('#edit_tempat_lahir').val(res.tempat_lahir ?? '');
                        $('#edit_tgl_lahir').val(res.tgl_lahir ?? '');
                        $('#edit_alamat').val(res.alamat ?? '');
                        $('#edit_status').val(res.status ? '1' : '0');
                        setupEmployeeHierarchy(document.getElementById('editForm'), res, true);
                        modal('modal-edit').show();
                    },
                    error: function(xhr) {
                        showErrorToast(xhr.responseJSON?.message ?? "Gagal mengambil data edit",
                            `${window.location.origin}/assets/static/icon/error.svg`);
                    }
                });
            });

            $('#editForm').on('submit', function(e) {
                e.preventDefault();
                let uuid = $('#edit_uuid').val(),
                    url = updateUrlTemplate.replace(':uuid', uuid),
                    formData = new FormData(this),
                    submitBtn = $('#editForm button[type="submit"]');
                $('.is-invalid').removeClass('is-invalid');
                $('#editForm .text-danger').text('');
                $.ajax({
                    url: url,
                    method: 'POST',
                    data: formData,
                    processData: false,
                    contentType: false,
                    beforeSend: function() {
                        submitBtn.prop('disabled', true).html(
                            '<span class="spinner-border spinner-border-sm me-2"></span>Menyimpan...'
                        );
                    },
                    success: function(res) {
                        modal('modal-edit').hide();
                        showSuccessToast(res.message ?? "Data berhasil diperbarui",
                            `${window.location.origin}/assets/static/icon/success.svg`);
                        table.ajax.reload(null, false);
                    },
                    error: function(err) {
                        if (err.status === 422) {
                            $.each(err.responseJSON.errors, function(key, value) {
                                $(`#edit_${key}`).addClass('is-invalid');
                                $(`#edit_${key}_error`).text(value[0]);
                            });
                        } else {
                            showErrorToast(err.responseJSON?.message ??
                                "Terjadi kesalahan saat memperbarui data",
                                `${window.location.origin}/assets/static/icon/error.svg`);
                        }
                    },
                    complete: function() {
                        submitBtn.prop('disabled', false).html('Simpan');
                    }
                });
            });

            $(document).on('click', '.delete-button', function() {
                let uuid = $(this).data('uuid'),
                    url = destroyUrlTemplate.replace(':uuid', uuid);
                Swal.fire({
                    title: 'Yakin ingin menghapus?',
                    text: 'Data karyawan akan dihapus permanen',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Hapus',
                    cancelButtonText: 'Batal'
                }).then(result => {
                    if (result.isConfirmed) {
                        $.ajax({
                            url: url,
                            type: 'DELETE',
                            beforeSend: function() {
                                $('.delete-button').prop('disabled', true);
                            },
                            success: function(res) {
                                showSuccessToast(res.message ?? 'Data berhasil dihapus',
                                    `${window.location.origin}/assets/static/icon/success.svg`
                                );
                                table.ajax.reload(null, false);
                            },
                            error: function(xhr) {
                                showErrorToast(xhr.responseJSON?.message ??
                                    'Data Gagal Dihapus',
                                    `${window.location.origin}/assets/static/icon/error.svg`
                                );
                            },
                            complete: function() {
                                $('.delete-button').prop('disabled', false);
                            }
                        });
                    }
                });
            });
        });
    </script>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const formImport = document.getElementById('form-import-karyawan');
            if (!formImport) return;
            const fileInput = document.getElementById('import-file');
            const btnTest = document.getElementById('btn-test-import');
            const btnImport = document.getElementById('btn-import-karyawan');
            const validationResult = document.getElementById('import-validation-result');
            const previewWrapper = document.getElementById('import-preview-wrapper');
            const previewBody = document.getElementById('import-preview-body');
            const testImportUrl = @json(route('karyawan.import.test'));
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

            fileInput.addEventListener('change', function() {
                btnImport.disabled = true;
                validationResult.innerHTML = '';
                validationResult.style.display = 'none';
                previewBody.innerHTML = '';
                previewWrapper.style.display = 'none';
            });

            btnTest.addEventListener('click', async function() {
                if (!fileInput.files || fileInput.files.length === 0) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'File belum dipilih',
                        text: 'Silakan pilih file Excel terlebih dahulu.'
                    });
                    return;
                }

                const file = fileInput.files[0];
                const allowedExtensions = ['xlsx', 'xls', 'csv'];
                const extension = file.name.split('.').pop().toLowerCase();

                if (!allowedExtensions.includes(extension)) {
                    Swal.fire({
                        icon: 'error',
                        title: 'Format file tidak valid',
                        text: 'Gunakan file XLSX, XLS, atau CSV.'
                    });
                    return;
                }

                if (file.size > 5 * 1024 * 1024) {
                    Swal.fire({
                        icon: 'error',
                        title: 'File terlalu besar',
                        text: 'Ukuran maksimal file adalah 5 MB.'
                    });
                    return;
                }

                const formData = new FormData();
                formData.append('file', file);
                btnTest.disabled = true;
                btnImport.disabled = true;
                btnTest.innerHTML =
                    '<span class="spinner-border spinner-border-sm me-1"></span>Memvalidasi...';
                validationResult.style.display = 'none';
                previewWrapper.style.display = 'none';

                try {
                    const response = await fetch(testImportUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': csrfToken
                        },
                        body: formData
                    });

                    const result = await response.json();
                    if (!response.ok) throw result;

                    renderValidationSummary(result);
                    renderPreview(result.preview || []);

                    if (result.success) {
                        btnImport.disabled = false;
                        Swal.fire({
                            icon: 'success',
                            title: 'Validasi Berhasil',
                            html: `<div class="text-start"><strong>${result.summary.valid}</strong> data valid.<br><strong>${result.summary.insert}</strong> data akan ditambahkan.<br><strong>${result.summary.update}</strong> data akan diperbarui.</div>`
                        });
                    } else {
                        btnImport.disabled = true;
                        Swal.fire({
                            icon: 'error',
                            title: 'Validasi Gagal',
                            html: `Ditemukan <strong>${result.summary.error}</strong> baris yang bermasalah.`
                        });
                    }
                } catch (error) {
                    btnImport.disabled = true;
                    let message = error.message || 'Terjadi kesalahan saat melakukan validasi.';
                    if (error.errors) message = Object.values(error.errors).flat().join('<br>');
                    validationResult.innerHTML =
                        `<div class="alert alert-danger"><strong>Validasi gagal.</strong><br>${message}</div>`;
                    validationResult.style.display = 'block';
                    Swal.fire({
                        icon: 'error',
                        title: 'Validasi Gagal',
                        html: message
                    });
                } finally {
                    btnTest.disabled = false;
                    btnTest.innerHTML = '<i class="ti ti-check me-1"></i>Tes / Validasi';
                }
            });

            function renderValidationSummary(result) {
                const summary = result.summary;
                const alertClass = result.success ? 'alert-success' : 'alert-danger';
                let html =
                    `<div class="alert ${alertClass}"><div class="fw-bold mb-3">${escapeHtml(result.message)}</div><div class="row g-2 text-center"><div class="col-4 col-md-2"><small class="text-muted">Total</small><div class="fs-3 fw-bold">${summary.total}</div></div><div class="col-4 col-md-2"><small class="text-muted">Valid</small><div class="fs-3 fw-bold text-success">${summary.valid}</div></div><div class="col-4 col-md-2"><small class="text-muted">Insert</small><div class="fs-3 fw-bold text-primary">${summary.insert}</div></div><div class="col-4 col-md-2"><small class="text-muted">Update</small><div class="fs-3 fw-bold text-warning">${summary.update}</div></div><div class="col-4 col-md-2"><small class="text-muted">Error</small><div class="fs-3 fw-bold text-danger">${summary.error}</div></div><div class="col-4 col-md-2"><small class="text-muted">Warning</small><div class="fs-3 fw-bold">${summary.warning}</div></div></div></div>`;

                if (result.errors?.length) {
                    html +=
                        '<div class="alert alert-danger"><strong>Data yang harus diperbaiki:</strong><hr class="my-2"><ul class="mb-0">';
                    result.errors.forEach(error => {
                        html +=
                            `<li class="mb-2"><strong>Baris ${error.row}</strong>${error.nip?' - NIP: '+escapeHtml(error.nip):''}${error.nama?' - '+escapeHtml(error.nama):''}<ul>`;
                        error.messages.forEach(message => html += `<li>${escapeHtml(message)}</li>`);
                        html += '</ul></li>';
                    });
                    html += '</ul></div>';
                }

                if (result.warnings?.length) {
                    html +=
                        '<div class="alert alert-warning"><strong>Peringatan:</strong><hr class="my-2"><ul class="mb-0">';
                    result.warnings.forEach(warning => html +=
                        `<li>Baris ${warning.row} - ${warning.messages.map(escapeHtml).join(', ')}</li>`);
                    html += '</ul></div>';
                }

                validationResult.innerHTML = html;
                validationResult.style.display = 'block';
            }

            function renderPreview(data) {
                previewBody.innerHTML = '';
                if (!data.length) {
                    previewWrapper.style.display = 'none';
                    return;
                }

                data.forEach(function(item) {
                    const tr = document.createElement('tr');
                    if (!item.valid) tr.classList.add('table-danger');

                    const actionBadge = item.action === 'INSERT' ?
                        '<span class="badge bg-success">INSERT</span>' :
                        '<span class="badge bg-warning text-dark">UPDATE</span>';

                    const statusBadge = item.valid ?
                        '<span class="badge bg-success">Valid</span>' :
                        '<span class="badge bg-danger">Error</span>';

                    tr.innerHTML =
                        `<td>${item.row}</td><td>${escapeHtml(item.nip)}</td><td>${escapeHtml(item.nama_lengkap)}</td><td>${escapeHtml(item.email)}</td><td>${escapeHtml(item.divisi)}</td><td>${escapeHtml(item.posisi)}</td><td>${actionBadge}</td><td>${statusBadge}</td>`;
                    previewBody.appendChild(tr);
                });

                previewWrapper.style.display = 'block';
            }

            formImport.addEventListener('submit', function(event) {
                event.preventDefault();

                if (btnImport.disabled) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Validasi diperlukan',
                        text: 'Klik Tes / Validasi terlebih dahulu.'
                    });
                    return;
                }

                Swal.fire({
                    icon: 'question',
                    title: 'Import data karyawan?',
                    text: 'Data akan ditambahkan atau diperbarui berdasarkan NIP.',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Import',
                    cancelButtonText: 'Batal'
                }).then(result => {
                    if (result.isConfirmed) formImport.submit();
                });
            });

            document.getElementById('modal-import').addEventListener('hidden.bs.modal', function() {
                formImport.reset();
                btnImport.disabled = true;
                validationResult.innerHTML = '';
                validationResult.style.display = 'none';
                previewBody.innerHTML = '';
                previewWrapper.style.display = 'none';
            });

            function escapeHtml(value) {
                if (value === null || value === undefined) return '';
                const div = document.createElement('div');
                div.textContent = String(value);
                return div.innerHTML;
            }
        });
    </script>
@endpush

@push('modal')

    @if ($isEmployeeAdmin)
        <div class="modal modal-blur fade" id="modal-import" tabindex="-1" aria-labelledby="employee-import-title"
            aria-hidden="true" @if ($errors->has('file')) data-open-on-error @endif>
            <div class="modal-dialog modal-lg" role="document">
                <form id="form-import-karyawan" action="{{ route('karyawan.import') }}" method="POST"
                    enctype="multipart/form-data">
                    @csrf
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="employee-import-title">Impor Data Karyawan</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"
                                aria-label="Tutup"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label" for="import-file">File Excel</label>
                                <input type="file" name="file" id="import-file" class="form-control"
                                    accept=".xlsx,.xls,.csv" required>
                                <small class="text-muted">Format file: .xlsx, .xls, .csv</small>
                            </div>
                            <div class="alert alert-info">
                                <strong>Catatan:</strong> Pastikan format header file sesuai template.
                            </div>
                            <p class="mb-3">
                                Belum mempunyai template import?
                                <a href="{{ asset('assets/static/template/template-import-karyawan.xlsx') }}"
                                    download>Download template</a>
                            </p>
                            <div id="import-validation-result" style="display:none"></div>
                            <div id="import-preview-wrapper" class="table-responsive mt-3" style="display:none">
                                <h5 class="mb-2">Preview Import</h5>
                                <table class="table table-sm table-bordered table-hover">
                                    <thead>
                                        <tr>
                                            <th>Baris</th>
                                            <th>NIP</th>
                                            <th>Nama</th>
                                            <th>Email</th>
                                            <th>Divisi</th>
                                            <th>Posisi</th>
                                            <th>Action</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody id="import-preview-body"></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-sm" data-bs-dismiss="modal">Batal</button>
                            <button type="button" id="btn-test-import" class="btn btn-sm btn-outline-primary">
                                <i class="ti ti-check me-1"></i>Tes / Validasi
                            </button>
                            <button type="submit" id="btn-import-karyawan" class="btn btn-sm btn-primary" disabled>
                                <i class="ti ti-upload me-1"></i>Import Sekarang
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal modal-blur fade" id="modal-tambah" tabindex="-1" aria-labelledby="employee-create-title"
            aria-hidden="true" @if ($errors->any() && !$errors->has('file')) data-open-on-error @endif>
            <div class="modal-dialog modal-xl" role="document">
                <div class="modal-content">
                    <form id="newEmployeeForm" class="management-form" action="{{ route('karyawan.store') }}"
                        method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title" id="employee-create-title">Karyawan Baru</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"
                                aria-label="Tutup"></button>
                        </div>

                        <div class="modal-body">
                            <div class="row">
                                @include('karyawan.hierarchy-fields', ['editing' => false])

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">NIP</label>
                                    <input type="text" class="form-control" name="nip"
                                        value="{{ old('nip') }}" placeholder="Masukkan NIP" required>
                                    @error('nip')
                                        <small class="text-danger">{{ $message }}</small>
                                    @enderror
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Email</label>
                                    <input type="email" class="form-control" name="email"
                                        value="{{ old('email') }}" placeholder="Masukkan email" required>
                                    @error('email')
                                        <small class="text-danger">{{ $message }}</small>
                                    @enderror
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Nama Depan</label>
                                    <input type="text" class="form-control" name="nama_depan"
                                        value="{{ old('nama_depan') }}" placeholder="Masukkan nama depan" required>
                                    @error('nama_depan')
                                        <small class="text-danger">{{ $message }}</small>
                                    @enderror
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Nama Belakang</label>
                                    <input type="text" class="form-control" name="nama_belakang"
                                        value="{{ old('nama_belakang') }}" placeholder="Masukkan nama belakang">
                                    @error('nama_belakang')
                                        <small class="text-danger">{{ $message }}</small>
                                    @enderror
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Jenis Kelamin</label>
                                    <select class="form-select" name="jenis_kelamin">
                                        <option value="">-- Pilih Jenis Kelamin --</option>
                                        <option value="laki-laki"
                                            {{ old('jenis_kelamin') == 'laki-laki' ? 'selected' : '' }}>
                                            Laki-laki</option>
                                        <option value="perempuan"
                                            {{ old('jenis_kelamin') == 'perempuan' ? 'selected' : '' }}>
                                            Perempuan</option>
                                    </select>
                                    @error('jenis_kelamin')
                                        <small class="text-danger">{{ $message }}</small>
                                    @enderror
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">No HP</label>
                                    <input type="text" class="form-control" name="no_hp"
                                        value="{{ old('no_hp') }}" placeholder="Masukkan nomor HP">
                                    @error('no_hp')
                                        <small class="text-danger">{{ $message }}</small>
                                    @enderror
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Tempat Lahir</label>
                                    <input type="text" class="form-control" name="tempat_lahir"
                                        value="{{ old('tempat_lahir') }}" placeholder="Masukkan tempat lahir">
                                    @error('tempat_lahir')
                                        <small class="text-danger">{{ $message }}</small>
                                    @enderror
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Tanggal Lahir</label>
                                    <input type="date" class="form-control" name="tgl_lahir"
                                        value="{{ old('tgl_lahir') }}">
                                    @error('tgl_lahir')
                                        <small class="text-danger">{{ $message }}</small>
                                    @enderror
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Status</label>
                                    <select class="form-select" name="status">
                                        <option value="1" {{ old('status', 1) == 1 ? 'selected' : '' }}>Aktif
                                        </option>
                                        <option value="0" {{ old('status') == 0 ? 'selected' : '' }}>Nonaktif
                                        </option>
                                    </select>
                                    @error('status')
                                        <small class="text-danger">{{ $message }}</small>
                                    @enderror
                                </div>

                                <div class="col-md-12 mb-3">
                                    <label class="form-label">Alamat</label>
                                    <textarea class="form-control" name="alamat" rows="3" placeholder="Masukkan alamat">{{ old('alamat') }}</textarea>
                                    @error('alamat')
                                        <small class="text-danger">{{ $message }}</small>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-sm" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="modal modal-blur fade" id="modal-edit" tabindex="-1" aria-labelledby="employee-edit-title"
            aria-hidden="true">
            <div class="modal-dialog modal-xl" role="document">
                <form id="editForm" class="management-form" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="_method" value="PUT">
                    <input type="hidden" id="edit_uuid" name="uuid">

                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="employee-edit-title">Edit Karyawan</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"
                                aria-label="Tutup"></button>
                        </div>

                        <div class="modal-body">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Foto / Avatar</label>
                                    <input type="file" id="edit_avatar" class="form-control" name="avatar"
                                        accept="image/*">
                                    <small class="text-danger" id="edit_avatar_error"></small>
                                </div>

                                @include('karyawan.hierarchy-fields', ['editing' => true])

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">NIP</label>
                                    <input type="text" id="edit_nip" name="nip" class="form-control">
                                    <small class="text-danger" id="edit_nip_error"></small>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Email</label>
                                    <input type="email" id="edit_email" name="email" class="form-control" required>
                                    <small class="text-danger" id="edit_email_error"></small>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Nama Depan</label>
                                    <input type="text" id="edit_nama_depan" name="nama_depan" class="form-control"
                                        required>
                                    <small class="text-danger" id="edit_nama_depan_error"></small>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Nama Belakang</label>
                                    <input type="text" id="edit_nama_belakang" name="nama_belakang"
                                        class="form-control">
                                    <small class="text-danger" id="edit_nama_belakang_error"></small>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Jenis Kelamin</label>
                                    <select id="edit_jenis_kelamin" name="jenis_kelamin" class="form-select">
                                        <option value="">-- Pilih Jenis Kelamin --</option>
                                        <option value="laki-laki">Laki-laki</option>
                                        <option value="perempuan">Perempuan</option>
                                    </select>
                                    <small class="text-danger" id="edit_jenis_kelamin_error"></small>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">No HP</label>
                                    <input type="tel" id="edit_no_hp" name="no_hp" class="form-control"
                                        maxlength="20">
                                    <small class="text-danger" id="edit_no_hp_error"></small>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Tempat Lahir</label>
                                    <input type="text" id="edit_tempat_lahir" name="tempat_lahir"
                                        class="form-control">
                                    <small class="text-danger" id="edit_tempat_lahir_error"></small>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Tanggal Lahir</label>
                                    <input type="date" id="edit_tgl_lahir" name="tgl_lahir" class="form-control">
                                    <small class="text-danger" id="edit_tgl_lahir_error"></small>
                                </div>

                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Status</label>
                                    <select id="edit_status" name="status" class="form-select">
                                        <option value="1">Aktif</option>
                                        <option value="0">Nonaktif</option>
                                    </select>
                                    <small class="text-danger" id="edit_status_error"></small>
                                </div>

                                <div class="col-md-12 mb-3">
                                    <label class="form-label">Alamat</label>
                                    <textarea id="edit_alamat" name="alamat" class="form-control" rows="3"></textarea>
                                    <small class="text-danger" id="edit_alamat_error"></small>
                                </div>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-sm" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="modal modal-blur fade" id="modal-detail" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
            <div class="modal-content">

                <div class="modal-header">
                    <h5 class="modal-title">Detail Karyawan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">
                    <div class="row align-items-center mb-4">
                        <div class="col-md-3 text-center">
                            <span id="detail_avatar" class="avatar avatar-2xl rounded-circle"
                                style="background-image:url('{{ asset('assets/static/avatars/default.jpg') }}');width:120px;height:120px"></span>
                        </div>

                        <div class="col-md-3 text-center">
                            <img id="detail_qr_code" src="{{ asset('assets/static/avatars/default.jpg') }}"
                                alt="QR Code" style="width:120px;height:120px;object-fit:contain">
                        </div>

                        <div class="col-md-4">
                            <h2 class="mb-1" id="detail_nama_lengkap">-</h2>
                            <div class="text-secondary mb-2" id="detail_departemen">-</div>
                            <div class="text-secondary mb-2" id="detail_divisi">-</div>
                            <div class="text-secondary mb-2" id="detail_posisi">-</div>
                            <div id="detail_status_badge"></div>
                        </div>
                    </div>

                    <div class="hr-text">Informasi Karyawan</div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="form-label">NIP</div>
                            <div class="form-control-plaintext" id="detail_nip">-</div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-label">Email</div>
                            <div class="form-control-plaintext" id="detail_email">-</div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-label">No HP</div>
                            <div class="form-control-plaintext" id="detail_no_hp">-</div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-label">Jenis Kelamin</div>
                            <div class="form-control-plaintext" id="detail_jenis_kelamin">-</div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-label">Tempat Lahir</div>
                            <div class="form-control-plaintext" id="detail_tempat_lahir">-</div>
                        </div>

                        <div class="col-md-6">
                            <div class="form-label">Tanggal Lahir</div>
                            <div class="form-control-plaintext" id="detail_tgl_lahir">-</div>
                        </div>

                        <div class="col-md-12">
                            <div class="form-label">Alamat</div>
                            <div class="form-control-plaintext" id="detail_alamat">-</div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>

            </div>
        </div>
    </div>

@endpush
