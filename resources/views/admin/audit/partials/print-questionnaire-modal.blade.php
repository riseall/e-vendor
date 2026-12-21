<div class="modal fade" id="modalPrintQuestionnaire" data-backdrop="static" tabindex="-1" role="dialog"
    aria-labelledby="staticBackdrop" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered" role="document">
        <div class="modal-content border-0 shadow-lg" style="border-radius:12px; overflow:hidden;">
            <div class="modal-header py-3 px-5 bg-light">
                <h5 class="modal-title font-weight-bolder text-dark mb-0">
                    <i class="fas fa-print text-primary mr-2"></i> Cetak / PDF Kuesioner Audit
                </h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Tutup">
                    <i aria-hidden="true" class="ki ki-close"></i>
                </button>
            </div>
            <div class="modal-body p-0 bg-light">
                <iframe id="iframePrintQuestionnaire" title="Cetak Kuesioner Audit"
                    style="width:100%; height:72vh; border:0; background:#fff;"></iframe>
            </div>
            <div class="modal-footer py-3 px-5 bg-light">
                <button type="button" class="btn btn-light-danger font-weight-bold" data-dismiss="modal">
                    <i class="fas fa-times mr-1"></i> Tutup
                </button>
                <button type="button" id="btnPrintQuestionnaireIframe" class="btn btn-primary font-weight-bolder">
                    <i class="fas fa-print mr-1"></i> Cetak / Simpan PDF
                </button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
    <script>
        $(function() {
            $(document).on('click', '.js-print-questionnaire-modal', function() {
                var url = $(this).data('url');
                if (!url) return;
                $('#iframePrintQuestionnaire').attr('src', url);
                $('#modalPrintQuestionnaire').modal('show');
            });

            $('#btnPrintQuestionnaireIframe').on('click', function() {
                var iframe = document.getElementById('iframePrintQuestionnaire');
                if (iframe && iframe.contentWindow) {
                    iframe.contentWindow.focus();
                    iframe.contentWindow.print();
                }
            });

            $('#modalPrintQuestionnaire').on('hidden.bs.modal', function() {
                $('#iframePrintQuestionnaire').attr('src', 'about:blank');
            });
        });
    </script>
@endpush
