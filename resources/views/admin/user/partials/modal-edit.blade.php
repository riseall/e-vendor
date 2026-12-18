<!-- Modal Edit User -->
<div class="modal fade" id="modalEditUser" data-backdrop="static" tabindex="-1" role="dialog"
    aria-labelledby="staticBackdrop" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content shadow-lg border-0" style="border-radius:12px;">
            <div class="modal-header border-bottom py-4 px-6">
                <h5 class="modal-title font-weight-bolder text-dark" id="modalEditUserLabel">Edit Data User</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <i aria-hidden="true" class="ki ki-close"></i>
                </button>
            </div>
            <form id="formEditUser">
                @csrf
                @method('PUT')
                <input type="hidden" id="edit_user_id" name="user_id" />
                <div class="modal-body p-6">
                    <x-vendor-input name="name" id="edit_name" label="Nama Lengkap" required
                        labelClass="font-weight-bold" leftIcon="fas fa-user text-muted" />

                    <x-vendor-input name="username" id="edit_username" label="Username" required
                        labelClass="font-weight-bold" leftIcon="fas fa-id-card text-muted" />

                    <x-vendor-input name="email" id="edit_email" type="email" label="Email" required
                        labelClass="font-weight-bold" leftIcon="fas fa-envelope text-muted" />

                    <x-vendor-input name="password" id="edit_password" type="password"
                        label="Password Baru (Kosongkan jika tidak diubah)" placeholder="Password baru..."
                        labelClass="font-weight-bold" leftIcon="fas fa-lock text-muted">
                        <div class="input-group-append">
                            <span class="input-group-text cursor-pointer bg-white" id="btnToggleEditPassword"
                                style="cursor: pointer;" title="Lihat Password">
                                <i class="fas fa-eye text-muted" id="iconToggleEditPassword"></i>
                            </span>
                        </div>
                    </x-vendor-input>

                    <div class="form-group">
                        <label class="font-weight-bold d-block" for="edit_select_role">Pilih Role</label>
                        <select name="role" id="edit_select_role" class="form-control select2" style="width: 100%;">
                            <option value="">-- Pilih Role --</option>
                            @if (isset($roles))
                                @foreach ($roles as $roleItem)
                                    <option value="{{ $roleItem->name }}">{{ $roleItem->name }}</option>
                                @endforeach
                            @endif
                        </select>
                    </div>

                    <x-vendor-radio name="locale" label="Bahasa Sistem"
                        :options="[
                            ['value' => 'id', 'label' => 'Indonesia'],
                            ['value' => 'en', 'label' => 'English'],
                            ['value' => 'zh', 'label' => '中文'],
                        ]" />

                    <div class="form-group mb-0">
                        <div class="d-flex align-items-center">
                            <span class="switch switch-outline switch-icon switch-success mr-3">
                                <label>
                                    <input type="checkbox" name="is_active" id="edit_is_active" value="1" />
                                    <span></span>
                                </label>
                            </span>
                            <span class="font-weight-bold text-dark">Aktifkan Akun</span>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top py-3 px-6">
                    <button type="button" class="btn btn-light-danger font-weight-bold"
                        data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary font-weight-bold px-6" id="btnUpdateUser">
                        <i class="fas fa-check mr-1" style="font-size:.8rem;"></i> Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        $(document).ready(function() {
            // Select2 Role Edit
            $('#edit_select_role').select2({
                placeholder: '-- Pilih Role --',
                dropdownParent: $('#modalEditUser'),
                width: '100%'
            });

            // Toggle view password
            $(document).on('click', '#btnToggleEditPassword', function() {
                var input = $('#edit_password');
                var icon = $('#iconToggleEditPassword');
                if (input.attr('type') === 'password') {
                    input.attr('type', 'text');
                    icon.removeClass('fa-eye').addClass('fa-eye-slash');
                    $(this).attr('title', 'Sembunyikan Password');
                } else {
                    input.attr('type', 'password');
                    icon.removeClass('fa-eye-slash').addClass('fa-eye');
                    $(this).attr('title', 'Lihat Password');
                }
            });

            // Open Edit Modal
            $(document).on('click', '.btn-edit-user', function() {
                var id = $(this).data('id');
                var name = $(this).data('name');
                var username = $(this).data('username');
                var email = $(this).data('email');
                var role = $(this).data('role');
                var locale = $(this).data('locale');
                var isActive = $(this).data('is-active');

                $('#edit_user_id').val(id);
                $('#edit_name').val(name);
                $('#edit_username').val(username);
                $('#edit_email').val(email);
                $('#edit_password').val('').attr('type', 'password');
                $('#iconToggleEditPassword').removeClass('fa-eye-slash').addClass('fa-eye');
                $('#btnToggleEditPassword').attr('title', 'Lihat Password');
                $('#edit_select_role').val(role).trigger('change');
                $('#formEditUser input[name="locale"][value="' + (locale || 'id') + '"]').prop('checked', true);
                $('#edit_is_active').prop('checked', isActive == 1);

                $('#modalEditUser').modal('show');
            });

            $('#modalEditUser').on('hidden.bs.modal', function() {
                $('#edit_password').attr('type', 'password');
                $('#iconToggleEditPassword').removeClass('fa-eye-slash').addClass('fa-eye');
                $('#btnToggleEditPassword').attr('title', 'Lihat Password');
            });

            // Handle Update User Submit
            $('#formEditUser').on('submit', function(e) {
                e.preventDefault();
                var id = $('#edit_user_id').val();
                var btn = $('#btnUpdateUser');
                btn.addClass('spinner spinner-white spinner-right').attr('disabled', true);

                $.ajax({
                    url: "{{ route('user.update', ':id') }}".replace(':id', id).replace('%3Aid',
                        id),
                    method: "POST",
                    dataType: 'json',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    data: $(this).serialize(),
                    success: function(res) {
                        $('#modalEditUser').modal('hide');
                        if (typeof showToast === 'function') {
                            showToast('success', 'Berhasil', res.message ||
                                'Data user telah diperbarui.');
                        }
                        if ($.fn.DataTable.isDataTable('#kt_datatable')) {
                            $('#kt_datatable').DataTable().ajax.reload();
                        }
                    },
                    error: function(err) {
                        var msg = "Terjadi kesalahan saat memperbarui user.";
                        if (err.responseJSON && err.responseJSON.errors) {
                            var errs = err.responseJSON.errors;
                            var firstKey = Object.keys(errs)[0];
                            msg = errs[firstKey][0];
                        } else if (err.responseJSON && err.responseJSON.message) {
                            msg = err.responseJSON.message;
                        }
                        if (typeof showToast === 'function') {
                            showToast('error', 'Gagal', msg);
                        }
                    },
                    complete: function() {
                        btn.removeClass('spinner spinner-white spinner-right').removeAttr(
                            'disabled');
                    }
                });
            });
        });
    </script>
@endpush
