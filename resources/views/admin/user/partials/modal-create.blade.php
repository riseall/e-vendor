<!-- Modal Tambah User -->
<div class="modal fade" id="modalTambahUser" data-backdrop="static" tabindex="-1" role="dialog"
    aria-labelledby="staticBackdrop" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document">
        <div class="modal-content shadow-lg border-0" style="border-radius:12px;">
            <div class="modal-header border-bottom py-4 px-6">
                <h5 class="modal-title font-weight-bolder text-dark" id="modalTambahUserLabel">Tambah User Supplier</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <i aria-hidden="true" class="ki ki-close"></i>
                </button>
            </div>
            <form id="formTambahUser">
                @csrf
                <div class="modal-body p-6">
                    <div class="row">
                        <div class="col-md-6">
                            <x-vendor-input name="supplier_name" id="supplier_name" label="Nama Perusahaan / Vendor"
                                placeholder="Nama Perusahaan / Vendor" required labelClass="font-weight-bold"
                                leftIcon="fas fa-building text-muted" />
                        </div>
                        <div class="col-md-6">
                            <x-vendor-input name="supplier_username" id="supplier_username" label="Username"
                                placeholder="Username untuk login" required labelClass="font-weight-bold"
                                leftIcon="fas fa-user text-muted" />
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6">
                            <x-vendor-input name="supplier_email" id="supplier_email" type="email" label="Email"
                                placeholder="Email aktif vendor" required labelClass="font-weight-bold"
                                leftIcon="fas fa-envelope text-muted" />
                        </div>
                        <div class="col-md-6">
                            <div class="form-group mb-2">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <label class="font-weight-bold mb-0">Password Akun <span
                                            class="text-danger">*</span></label>
                                    <button type="button"
                                        class="btn btn-xs btn-light-primary font-weight-bolder py-0 px-2"
                                        id="btn_generate_password">
                                        <i class="fas fa-dice mr-1"></i> Generate
                                    </button>
                                </div>
                                <div class="input-group">
                                    <div class="input-group-prepend">
                                        <span class="input-group-text"><i class="fas fa-lock text-muted"></i></span>
                                    </div>
                                    <input type="text" name="password" id="supplier_password" class="form-control"
                                        placeholder="Password (min. 6 karakter)" required autocomplete="off" />
                                    <div class="input-group-append">
                                        <button class="btn btn-secondary border" type="button" id="btn_copy_password"
                                            title="Salin Password">
                                            <i class="fas fa-copy"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row mt-2">
                        <div class="col-md-6">
                            <x-vendor-radio name="locale" label="Bahasa Sistem" selected="id"
                                :options="[
                                    ['value' => 'id', 'label' => 'Indonesia'],
                                    ['value' => 'en', 'label' => 'English'],
                                    ['value' => 'zh', 'label' => '中文'],
                                ]" />
                        </div>
                        <div class="col-md-6">
                            <div class="form-group mb-0">
                                <label class="font-weight-bold">Role Akun</label>
                                <div>
                                    <span class="label label-lg label-light-primary label-inline font-weight-bold">
                                        Supplier
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top py-3 px-6">
                    <button type="button" class="btn btn-light-danger font-weight-bold"
                        data-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary font-weight-bold px-6" id="btnSimpan">
                        <i class="fas fa-check mr-1" style="font-size:.8rem;"></i> Simpan User
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        $(document).ready(function() {
            // Password Generator
            $('#btn_generate_password').on('click', function() {
                var charsUpper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
                var charsLower = 'abcdefghijkmnpqrstuvwxyz';
                var charsNum = '23456789';
                var charsSpecial = '!@#$%&*';

                var pass = 'Vnd';
                for (var i = 0; i < 2; i++) pass += charsUpper.charAt(Math.floor(Math.random() * charsUpper.length));
                for (var i = 0; i < 2; i++) pass += charsLower.charAt(Math.floor(Math.random() * charsLower.length));
                for (var i = 0; i < 2; i++) pass += charsNum.charAt(Math.floor(Math.random() * charsNum.length));
                pass += charsSpecial.charAt(Math.floor(Math.random() * charsSpecial.length));

                $('#supplier_password').val(pass);
                if (typeof showToast === 'function') {
                    showToast('info', 'Password Dibuat', 'Password acak terisi: ' + pass);
                }
            });

            // Password Copy
            $('#btn_copy_password').on('click', function() {
                var pass = $('#supplier_password').val();
                if (!pass) {
                    if (typeof showToast === 'function') {
                        showToast('warning', 'Perhatian', 'Password masih kosong.');
                    }
                    return;
                }
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(pass).then(function() {
                        if (typeof showToast === 'function') {
                            showToast('success', 'Tersalin', 'Password berhasil disalin ke clipboard.');
                        }
                    }).catch(function() {
                        copyFallback(pass);
                    });
                } else {
                    copyFallback(pass);
                }
            });

            function copyFallback(text) {
                var $temp = $('<input>');
                $('body').append($temp);
                $temp.val(text).select();
                document.execCommand('copy');
                $temp.remove();
                if (typeof showToast === 'function') {
                    showToast('success', 'Tersalin', 'Password berhasil disalin ke clipboard.');
                }
            }

            // Reset modal on close
            $('#modalTambahUser').on('hidden.bs.modal', function() {
                $('#formTambahUser')[0].reset();
            });

            // Handle Create User Submit
            $('#formTambahUser').on('submit', function(e) {
                e.preventDefault();

                var btn = $('#btnSimpan');
                btn.addClass('spinner spinner-white spinner-right').attr('disabled', true);

                $.ajax({
                    url: "{{ route('user.store') }}",
                    method: "POST",
                    dataType: 'json',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    data: {
                        _token: "{{ csrf_token() }}",
                        user_type: 'supplier',
                        name: $('#supplier_name').val(),
                        username: $('#supplier_username').val(),
                        email: $('#supplier_email').val(),
                        password: $('#supplier_password').val(),
                        locale: $('#formTambahUser input[name="locale"]:checked').val() || 'id'
                    },
                    success: function(res) {
                        $('#modalTambahUser').modal('hide');
                        $('#formTambahUser')[0].reset();
                        if (typeof showToast === 'function') {
                            showToast('success', 'Berhasil', res.message || 'User berhasil ditambahkan.');
                        }
                        if ($.fn.DataTable.isDataTable('#kt_datatable')) {
                            $('#kt_datatable').DataTable().ajax.reload();
                        }
                    },
                    error: function(err) {
                        var msg = "Terjadi kesalahan saat menyimpan.";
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
                        btn.removeClass('spinner spinner-white spinner-right').removeAttr('disabled');
                    }
                });
            });
        });
    </script>
@endpush
