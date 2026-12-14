@push('scripts')
    <script>
        $(document).ready(function() {
            // Helper: Toast alert matching admin/user (vnd-swal-toast style + Font Awesome icons)
            function showToast(icon, title, message) {
                if (typeof Swal === 'undefined') return;

                var iconMap = {
                    'success': {
                        class: 'btn-outline-success',
                        iconClass: 'fas fa-check text-success'
                    },
                    'error': {
                        class: 'btn-outline-danger',
                        iconClass: 'fas fa-times text-danger'
                    },
                    'warning': {
                        class: 'btn-outline-warning',
                        iconClass: 'fas fa-exclamation text-warning'
                    },
                    'info': {
                        class: 'btn-outline-info',
                        iconClass: 'fas fa-info text-info'
                    }
                };
                var iconCfg = iconMap[icon] || iconMap['info'];

                Swal.fire({
                    html: '<div class="vnd-swal-toast-body">' +
                        '<div class="btn btn-icon ' + iconCfg.class + ' btn-circle btn-sm m-0">' +
                        '<i class="' + iconCfg.iconClass + '" style="font-size:1rem;"></i>' +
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

            // Expose showToast ke window agar dapat dipanggil dari partials
            window.showToast = showToast;

            // Delegated SweetAlert2 confirmation untuk form aksi evaluasi
            $(document).on('submit', 'form.js-swal-confirm', function(e) {
                var form = this;
                if (form.dataset.swalConfirmed === '1' || typeof Swal === 'undefined') {
                    return true;
                }
                e.preventDefault();

                Swal.fire({
                    title: form.dataset.swalTitle || 'Konfirmasi',
                    text: form.dataset.swalText || 'Apakah Anda yakin ingin melanjutkan?',
                    icon: form.dataset.swalIcon || 'question',
                    showCancelButton: true,
                    confirmButtonText: form.dataset.swalConfirmText || 'Ya, Lanjutkan',
                    cancelButtonText: 'Batal',
                    reverseButtons: true,
                    buttonsStyling: false,
                    customClass: {
                        confirmButton: (form.dataset.swalConfirmClass || 'btn btn-primary font-weight-bold') + ' ml-2',
                        cancelButton: 'btn btn-secondary font-weight-bold'
                    }
                }).then(function(result) {
                    if (result.value || result.isConfirmed) {
                        form.dataset.swalConfirmed = '1';
                        form.submit();
                    }
                });
            });

            // Flash toast matching admin/audit
            (function() {
                var $el = $('#vnd-flash');
                if (!$el.length || typeof Swal === 'undefined') return;
                var msgs = [{
                        key: 'success',
                        icon: 'success',
                        title: 'Sukses'
                    },
                    {
                        key: 'error',
                        icon: 'error',
                        title: 'Gagal'
                    },
                    {
                        key: 'warning',
                        icon: 'warning',
                        title: 'Peringatan'
                    },
                    {
                        key: 'info',
                        icon: 'info',
                        title: 'Informasi'
                    },
                ];
                msgs.forEach(function(m) {
                    var v = $el.data(m.key);
                    if (v) {
                        showToast(m.icon, m.title, v);
                    }
                });
            })();
        });
    </script>
@endpush
