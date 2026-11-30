@extends('layouts.app')

@section('title', 'User')
@section('header', 'User')
@section('sub header', 'Data Master')

@section('content')
    @include('management.notices')
    <div class="card management-card">
        <x-management-toolbar table-id="users-table" search-label="Cari nama atau email">
            <select class="form-select form-select-sm" name="status" data-table-filter aria-label="Status">
                <option value="">Semua status</option>
                <option value="1">Aktif</option>
                <option value="0">Nonaktif</option>
            </select>
        </x-management-toolbar>
        <table id="users-table" class="table table-sm table-vcenter management-table" data-management-table
            data-source="{{ route('user.getAllUser') }}" data-filename="users">
            <thead>
                <tr>
                    <th scope="col" data-column="full_name">Nama</th>
                    <th scope="col" data-column="email">Email</th>
                    <th scope="col" data-column="status" data-no-search>Status</th>
                    <th scope="col" data-column="action" data-no-order data-no-search>Aksi</th>
                </tr>
            </thead>
        </table>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('management:table-ready', ({ detail: { element, table: datatable } }) => {
            if (element.id !== 'users-table') return;
            const $ = window.jQuery;
            const userUrl = @json(route('user.update', ':uuid'));
            const editUserUrl = @json(route('user.edit', ':uuid'));
            const modal = window.tabler.Modal.getOrCreateInstance(document.getElementById('modal-edit'));
            $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content } });

            function refreshData(table) {
                table.ajax.reload(null, false);
            }

            //delete
            $('#users-table').on('click', '.delete-button', function() {

                const table = datatable;
                let data = table.row($(this).closest('tr')).data();

                Swal.fire({
                    title: 'Yakin ingin menghapus?',
                    text: "Data user akan dihapus permanen",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Hapus',
                    cancelButtonText: 'Batal'
                }).then((result) => {

                    if (result.isConfirmed) {

                        $.ajax({
                            url: userUrl.replace(':uuid', data.uuid),
                            type: 'DELETE',
                            beforeSend: () => {
                                $('.delete-button').prop('disabled', true);
                            },
                            success: function(res) {

                                refreshData(datatable);

                                showSuccessToast(
                                    res.message ?? 'User berhasil dihapus',
                                    `${window.location.origin}/assets/static/icon/success.svg`
                                );
                            },
                            error: function(xhr, status, errors) {

                                showErrorToast("Data Gagal Dihapus",
                                    `${window.location.origin}/assets/static/icon/error.svg`
                                )
                            },
                            complete: () => {
                                $('.delete-button').prop('disabled', false);
                            }
                        });

                    }
                });
            });


            //edit
            $(document).ready(function() {
                const table = datatable;

                $('#users-table').on('click', '.edit-button', function() {
                    let data = table.row($(this).closest('tr')).data();

                    $.get(editUserUrl.replace(':uuid', data.uuid), function(user) {
                        openEditModal(user);
                    });
                });

                $('#edit_avatar').on('change', function() {
                    const file = this.files[0];

                    if (!file) {
                        return;
                    }

                    const reader = new FileReader();

                    reader.onload = function(e) {
                        $('#edit_avatar_preview').attr('src', e.target.result);
                    };

                    reader.readAsDataURL(file);
                });

                $('#editCheckPermissionAll').on('change', function() {
                    $('.permission-checkbox:not(.role-permission)')
                        .prop('checked', this.checked);
                    $('.group-check').prop('checked', this.checked);
                });

                $(document).on('change', '.group-check', function() {
                    let groupClass = $(this).data('group');

                    $('.' + groupClass + ' .permission-checkbox:not(.role-permission)')
                        .prop('checked', this.checked);

                    updateEditAllCheck();
                });

                $(document).on('change', '.permission-checkbox', function() {
                    updateEditGroupChecks();
                    updateEditAllCheck();
                });

                function updateEditGroupChecks() {
                    $('.group-check').each(function() {

                        let groupClass = $(this).data('group');
                        let total = $('.' + groupClass + ' .permission-checkbox').length;
                        let checked = $('.' + groupClass + ' .permission-checkbox:checked').length;

                        $(this).prop('checked', total === checked);
                    });
                }

                function updateEditAllCheck() {
                    let total = $('.permission-checkbox').length;
                    let checked = $('.permission-checkbox:checked').length;

                    $('#editCheckPermissionAll').prop('checked', total === checked);
                }

                const rolesData = @json($roles);

                function applyRolePermissions(roleName) {
                    $('.permission-checkbox')
                        .prop('checked', false)
                        .prop('disabled', false)
                        .removeClass('role-permission');

                    let role = rolesData.find(r => r.name === roleName);

                    if (role && role.permissions) {
                        role.permissions.forEach(function(permission) {
                            $('.permission-checkbox').filter((_, input) => input.value === permission.name)
                                .prop('checked', true)
                                .prop('disabled', true)
                                .addClass('role-permission');
                        });
                    }
                }

                $('#edit_role').on('change', function() {
                    applyRolePermissions($(this).val());
                    updateEditGroupChecks();
                    updateEditAllCheck();
                });

                function openEditModal(user) {
                    $('.is-invalid').removeClass('is-invalid');
                    $('.invalid-feedback').text('');
                    const accessDetails = document.getElementById('user-access-details');
                    if (accessDetails) accessDetails.open = false;

                    $('#edit_uuid').val(user.uuid);
                    $('#edit_nama_depan').val(user.nama_depan);
                    $('#edit_nama_belakang').val(user.nama_belakang);
                    $('#edit_email').val(user.email).prop('readOnly', user.keycloak_linked);
                    $('#edit_is_active').val(user.is_active ? '1' : '0');

                    $('#edit_avatar_preview').attr(
                        'src',
                        user.avatar ?
                        (user.avatar.includes('http') ? user.avatar : '/storage/' + user.avatar) :
                        'https://ui-avatars.com/api/?name=' +
                        encodeURIComponent((user.nama_depan ?? '') + ' ' + (user.nama_belakang ?? '')) +
                        '&background=1e40af&color=fff&size=256&rounded=true&bold=true'
                    );

                    $('#edit_avatar').val('');

                    let roleName = user.roles && user.roles.length > 0 ?
                        user.roles[0].name :
                        '';

                    $('#edit_role').val(roleName).prop('disabled', user.protected_role);

                    applyRolePermissions(roleName);

                    if (user.permissions && user.permissions.length > 0) {
                        user.permissions.forEach(function(permission) {
                            let value = typeof permission === 'object' ?
                                permission.name :
                                permission;

                            $('.permission-checkbox:not(.role-permission)').filter((_, input) => input.value === value)
                                .prop('checked', true);
                        });
                    }

                    updateEditGroupChecks();
                    updateEditAllCheck();

                    modal.show();
                }

                // Submit Form
                $('#editForm').on('submit', function(e) {
                    e.preventDefault();
                    let uuid = $('#edit_uuid').val();
                    let formData = new FormData(this);

                    $.ajax({
                        url: userUrl.replace(':uuid', uuid),
                        method: 'POST',
                        data: formData,
                        processData: false,
                        contentType: false,
                        success: function(res) {
                            refreshData(datatable);
                            modal.hide();
                            showSuccessToast(
                                "Data Berhasil Diubah",
                                `${window.location.origin}/assets/static/icon/success.svg`
                            );
                        },
                        error: function(err) {
                            if (err.status === 422) {
                                let errors = err.responseJSON.errors;
                                $.each(errors, function(key, value) {
                                    $(`#edit_${key}`).addClass('is-invalid');
                                    $(`#error_${key}`).text(value[0]);
                                    if (key === 'role' || key.startsWith('permissions')) {
                                        const details = document.getElementById('user-access-details');
                                        if (details) details.open = true;
                                    }
                                });
                            }
                            showErrorToast(
                                "Data Gagal Diubah",
                                `${window.location.origin}/assets/static/icon/error.svg`
                            );
                        }
                    });
                });
            });

        });
    </script>
@endpush


@push('modal')
    <div class="modal modal-blur fade" id="modal-edit" tabindex="-1" aria-labelledby="user-editor-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <form id="editForm" class="modal-content management-form">
                @csrf
                @method('PUT')
                <input type="hidden" id="edit_uuid" name="uuid">
                <div class="modal-header">
                    <h2 class="modal-title" id="user-editor-title">Edit User</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body p-3">
                    <div class="row g-3">
                        <div class="col-12 d-flex align-items-center gap-3">
                            <img id="edit_avatar_preview" class="avatar rounded-circle" alt="">
                            <div class="flex-grow-1">
                                <label class="form-label" for="edit_avatar">Avatar</label>
                                <input type="file" id="edit_avatar" name="avatar" class="form-control form-control-sm" accept="image/*">
                                <div class="invalid-feedback" id="error_avatar"></div>
                            </div>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="edit_nama_depan">Nama Depan</label>
                            <input type="text" id="edit_nama_depan" name="nama_depan" class="form-control form-control-sm" required>
                            <div class="invalid-feedback" id="error_nama_depan"></div>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label" for="edit_nama_belakang">Nama Belakang</label>
                            <input type="text" id="edit_nama_belakang" name="nama_belakang" class="form-control form-control-sm">
                            <div class="invalid-feedback" id="error_nama_belakang"></div>
                        </div>
                        <div class="col-sm-8">
                            <label class="form-label" for="edit_email">Email</label>
                            <input type="email" id="edit_email" name="email" class="form-control form-control-sm" required>
                            <div class="invalid-feedback" id="error_email"></div>
                        </div>
                        <div class="col-sm-4">
                            <label for="edit_is_active" class="form-label">Status Akun</label>
                            <select id="edit_is_active" name="is_active" class="form-select form-select-sm">
                                <option value="1">Aktif</option>
                                <option value="0">Nonaktif</option>
                            </select>
                            <div class="invalid-feedback" id="error_is_active"></div>
                        </div>
                    </div>

                    @can('permission.edit')
                        <details class="border rounded mt-3 p-2" id="user-access-details">
                            <summary class="fw-semibold">Role dan izin langsung</summary>
                            <div class="mt-2">
                                <label class="form-label" for="edit_role">Role</label>
                                <select id="edit_role" name="role" class="form-select form-select-sm">
                                    <option value="">Tanpa role</option>
                                    @foreach ($roles as $role)
                                        <option value="{{ $role->name }}">{{ Str::title($role->name) }}</option>
                                    @endforeach
                                </select>
                                <div class="invalid-feedback" id="error_role"></div>
                            </div>

                            <label class="form-check my-2">
                                <input type="checkbox" class="form-check-input" id="editCheckPermissionAll">
                                <span class="form-check-label">Pilih semua izin langsung</span>
                            </label>
                            <div class="permission-grid">
                                @foreach ($permissionGroups as $module => $permissions)
                                    <fieldset class="permission-module border rounded p-2 group-{{ $loop->iteration }}">
                                        <legend class="float-none w-auto px-1 mb-1 fs-4">{{ Str::headline($module ?: 'Lainnya') }}</legend>
                                        <label class="form-check mb-1">
                                            <input type="checkbox" class="form-check-input group-check" data-group="group-{{ $loop->iteration }}">
                                            <span class="form-check-label fw-medium">Pilih semua</span>
                                        </label>
                                        @foreach ($permissions as $permission)
                                            <label class="form-check mb-1">
                                                <input type="checkbox" class="form-check-input permission-checkbox" name="permissions[]" value="{{ $permission->name }}">
                                                <span class="form-check-label">{{ Str::headline(Str::after($permission->name, '.')) }}</span>
                                            </label>
                                        @endforeach
                                    </fieldset>
                                @endforeach
                            </div>
                        </details>
                    @endcan
                </div>

                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    </div>
@endpush
