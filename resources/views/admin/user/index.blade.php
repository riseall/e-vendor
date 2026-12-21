@extends('layouts.app', ['title' => 'Master User'])

@section('breadcrumb', 'Pengaturan')
@section('step', 'Master User')
@section('page_title', 'Master User')
@section('page_desc', 'Kelola akun pengguna, role, bahasa, dan status akses sistem.')

@section('content')
    {{-- Flash container untuk SweetAlert --}}
    <div id="vnd-flash" data-success="{{ session('success') }}" data-error="{{ session('error') }}"
        data-warning="{{ session('warning') }}" data-info="{{ session('info') }}" hidden></div>

    {{-- Stat Cards --}}
    @php
        $usersColl = collect($users ?? []);
        $totalUsers = $usersColl->count();
        $activeUsers = $usersColl->where('is_active', 1)->count();
        $supplierUsers = \App\Models\User::role('Supplier')->count();
    @endphp
    <div class="row mb-6">
        <x-dash-card :value="$totalUsers" label="Total User" icon="fas fa-users" type="primary" />
        <x-dash-card :value="$activeUsers" label="User Aktif" icon="fas fa-user-check" type="success" />
        <x-dash-card :value="$supplierUsers" label="Supplier" icon="fas fa-building" type="info" />
    </div>

    {{-- Main Card Container --}}
    <div class="vnd-card">
        <div class="vnd-card-head">
            <div>
                <div class="vnd-card-title">
                    <span class="vnd-card-title-dot"></span>
                    Daftar User Sistem
                </div>
                <div class="text-muted font-size-sm mt-1">
                    Daftar akun pengguna internal dan supplier yang terdaftar di sistem.
                </div>
            </div>
            <div class="d-flex align-items-center" style="gap:.6rem;">
                @can('user-create')
                    <button type="button" class="vnd-btn-filter style-none btn btn-primary font-weight-bolder px-4 text-white"
                        data-toggle="modal" data-target="#modalTambahUser">
                        <i class="fas fa-plus-circle icon-sm text-white" style="font-size:.7rem;"></i> User Baru
                    </button>
                @endcan
            </div>
        </div>

        <div class="card-body p-0 px-4 pt-5 pb-6">
            <div class="table-responsive">
                <table class="table tbl-vendor table-borderless" id="kt_datatable" style="width:100%;">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 60px;">No</th>
                            <th style="min-width: 180px;">Name</th>
                            <th style="min-width: 140px;">Username</th>
                            <th style="min-width: 180px;">Email</th>
                            <th class="text-center text-nowrap" style="min-width: 120px;">Roles</th>
                            <th class="text-center text-nowrap" style="min-width: 100px;">Bahasa</th>
                            <th class="text-center text-nowrap" style="min-width: 110px;">Status</th>
                            <th class="text-right text-nowrap" style="min-width: 120px;">Actions</th>
                        </tr>
                    </thead>
                </table>
            </div>
        </div>
    </div>

    <!-- Modals Partial -->
    @include('admin.user.partials.modal-create')
    @include('admin.user.partials.modal-edit')
@endsection

@push('scripts')
    <script src="{{ asset('js/widgets/select2.js') }}"></script>
    <script>
        var canEditUser = {{ auth()->user()->can('user-edit') ? 'true' : 'false' }};
        var canDeleteUser = {{ auth()->user()->can('user-delete') ? 'true' : 'false' }};

        // Shared toast notification helper standard vnd-swal-toast
        function showToast(type, title, message) {
            var iconClass = 'fa-check text-success';
            var btnClass = 'btn-outline-success';
            if (type === 'error') {
                iconClass = 'fa-times text-danger';
                btnClass = 'btn-outline-danger';
            } else if (type === 'warning') {
                iconClass = 'fa-exclamation text-warning';
                btnClass = 'btn-outline-warning';
            } else if (type === 'info') {
                iconClass = 'fa-info text-info';
                btnClass = 'btn-outline-info';
            }

            Swal.fire({
                html: '<div class="vnd-swal-toast-body">' +
                    '<div class="btn btn-icon ' + btnClass + ' btn-circle btn-sm m-0">' +
                    '<i class="fas ' + iconClass + '" style="font-size:1rem;"></i>' +
                    '</div>' +
                    '<div class="vnd-swal-toast-content">' +
                    '<div class="vnd-swal-toast__title">' + (title || 'Notifikasi') + '</div>' +
                    '<div class="vnd-swal-toast__text">' + message + '</div>' +
                    '</div>' +
                    '</div>',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                showCloseButton: true,
                timer: 3500,
                timerProgressBar: true,
                width: 360,
                padding: '0',
                customClass: {
                    popup: 'vnd-swal-toast shadow-sm',
                    closeButton: 'vnd-swal-toast__close',
                },
            });
        }

        $(document).ready(function() {
            // Flash Session helper jika ada redirect with flash message
            (function() {
                var $el = $('#vnd-flash');
                if (!$el.length) return;
                var messages = [{
                        key: 'success',
                        type: 'success',
                        title: 'Sukses'
                    },
                    {
                        key: 'error',
                        type: 'error',
                        title: 'Gagal'
                    },
                    {
                        key: 'warning',
                        type: 'warning',
                        title: 'Peringatan'
                    },
                    {
                        key: 'info',
                        type: 'info',
                        title: 'Informasi'
                    },
                ];
                messages.forEach(function(m) {
                    var msg = $el.data(m.key);
                    if (msg) {
                        showToast(m.type, m.title, msg);
                    }
                });
            })();

            var table = $('#kt_datatable').DataTable({
                responsive: true,
                processing: false,
                serverSide: false,
                dom: '<"d-flex justify-content-between align-items-center mb-4"lf>rtip',
                ajax: {
                    url: "{{ route('user.data') }}",
                    type: 'GET',
                },
                columns: [{
                        data: null,
                        orderable: false,
                        searchable: false,
                        className: 'text-center font-weight-bold vnd-cell-muted',
                        render: function(data, type, row, meta) {
                            return meta.row + meta.settings._iDisplayStart + 1;
                        }
                    },
                    {
                        data: 'name',
                        render: function(data) {
                            return '<div class="font-weight-bolder text-dark" style="font-size:.9rem;">' +
                                (data || '-') + '</div>';
                        }
                    },
                    {
                        data: 'username',
                        render: function(data) {
                            return '<code>' + (data || '-') + '</code>';
                        }
                    },
                    {
                        data: 'email',
                        render: function(data) {
                            return '<span class="text-dark-75 font-weight-bold" style="font-size:.83rem;">' +
                                (data || '-') + '</span>';
                        }
                    },
                    {
                        data: 'roles',
                        className: 'text-center text-nowrap',
                        title: 'Roles',
                        render: function(data) {
                            if (data && data.length > 0) {
                                var roleTags = {
                                    'Super Admin': 'vnd-tag--high',
                                    'Admin IT': 'vnd-tag--muted',
                                    'Verifikator': 'vnd-tag--on-site',
                                    'Procurement': 'vnd-tag--low',
                                    'Quality Assurance': 'vnd-tag--waiting',
                                    'Apoteker': 'vnd-tag--medium',
                                    'Supplier': 'vnd-tag--on-desk'
                                };
                                var badges = '';
                                $.each(data, function(index, role) {
                                    var tagClass = roleTags[role.name] ||
                                        'vnd-tag--waiting';
                                    badges += '<span class="vnd-tag ' + tagClass +
                                        ' mr-1">' + role.name + '</span>';
                                });
                                return badges;
                            }
                            return '<span class="vnd-tag vnd-tag--muted">No Role</span>';
                        }
                    },
                    {
                        data: 'locale',
                        className: 'text-center text-nowrap',
                        render: function(data) {
                            var labels = {
                                id: 'Indonesia',
                                en: 'English',
                                zh: '中文'
                            };
                            var text = labels[data] || (data ? data.toUpperCase() : '-');
                            return '<span class="vnd-tag vnd-tag--muted">' + text + '</span>';
                        }
                    },
                    {
                        data: 'is_active',
                        className: 'text-center text-nowrap',
                        render: function(data) {
                            return data == 1 ?
                                '<span class="vnd-status vnd-status--success"><i class="fas fa-check text-success" style="font-size:.65rem;"></i>Aktif</span>' :
                                '<span class="vnd-status vnd-status--rejected"><i class="fas fa-times text-danger" style="font-size:.65rem;"></i>Non-Aktif</span>';
                        }
                    },
                    {
                        data: 'id',
                        responsivePriority: -1,
                        className: 'text-right text-nowrap',
                        orderable: false,
                        render: function(data, type, full) {
                            var escAttr = function(val) {
                                return String(val ?? '').replace(/[&"'<>]/g, function(ch) {
                                    return {'&':'&amp;','"':'&quot;',"'":'&#39;','<':'&lt;','>':'&gt;'}[ch];
                                });
                            };
                            var roleName = (full.roles && full.roles.length) ? full.roles[0].name :
                                '';
                            var buttons = [];
                            if (canEditUser) {
                                buttons.push(`
                                    <button type="button" class="vnd-btn-detail vnd-btn-detail--warning btn-edit-user"
                                        data-id="${escAttr(data)}"
                                        data-name="${escAttr(full.name)}"
                                        data-username="${escAttr(full.username)}"
                                        data-email="${escAttr(full.email)}"
                                        data-role="${escAttr(roleName)}"
                                        data-locale="${escAttr(full.locale || 'id')}"
                                        data-is-active="${full.is_active ? 1 : 0}"
                                        title="Edit">
                                        <i class="fas fa-edit text-warning" style="font-size:.9rem;"></i>
                                    </button>
                                `);
                            }
                            if (canDeleteUser) {
                                buttons.push(`
                                    <button type="button" class="vnd-btn-detail vnd-btn-detail--danger btn-delete-user"
                                        data-id="${escAttr(data)}"
                                        data-name="${escAttr(full.name)}"
                                        title="Delete">
                                        <i class="fas fa-trash-alt text-danger" style="font-size:.9rem;"></i>
                                    </button>
                                `);
                            }
                            if (buttons.length === 0) {
                                return '<span class="text-muted">—</span>';
                            }
                            return '<div class="d-inline-flex flex-wrap justify-content-end align-items-center" style="gap:.35rem;">' +
                                buttons.join('') + '</div>';
                        },
                    }
                ],
            });

            // Handle Delete User
            $(document).on('click', '.btn-delete-user', function() {
                var btn = $(this);
                var id = btn.data('id') || btn.attr('data-id');
                var name = btn.data('name') || btn.attr('data-name');

                Swal.fire({
                    title: 'Hapus User?',
                    text: 'Apakah Anda yakin ingin menghapus user "' + name + '"?',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Hapus!',
                    cancelButtonText: 'Batal',
                    reverseButtons: true,
                    buttonsStyling: false,
                    customClass: {
                        confirmButton: 'btn btn-danger font-weight-bold mr-2',
                        cancelButton: 'btn btn-secondary font-weight-bold'
                    }
                }).then((result) => {
                    if (result.value || result.isConfirmed) {
                        var deleteUrl = "{{ route('user.destroy', ':id') }}".replace(':id', id)
                            .replace('%3Aid', id);
                        $.ajax({
                            url: deleteUrl,
                            type: 'POST',
                            dataType: 'json',
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': "{{ csrf_token() }}",
                                'X-HTTP-Method-Override': 'DELETE'
                            },
                            data: {
                                _token: "{{ csrf_token() }}",
                                _method: 'DELETE'
                            },
                            success: function(res) {
                                if (res && res.success) {
                                    showToast('success', 'Terhapus', res.message ||
                                        'User berhasil dihapus.');
                                    table.ajax.reload(null, false);
                                } else {
                                    showToast('error', 'Gagal', (res && res.message) ?
                                        res.message : 'Gagal menghapus user.');
                                }
                            },
                            error: function(err) {
                                var msg = 'Gagal menghapus user.';
                                if (err.responseJSON && err.responseJSON.message) {
                                    msg = err.responseJSON.message;
                                }
                                showToast('error', 'Gagal', msg);
                            }
                        });
                    }
                });
            });
        });
    </script>
@endpush
