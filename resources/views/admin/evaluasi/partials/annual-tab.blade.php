<div class="d-flex align-items-center justify-content-between mb-4 flex-wrap">
    <div class="mr-4 mb-2 mb-md-0">
        <h5 class="font-weight-bolder text-dark mb-1">
            <i class="fas fa-award text-primary mr-2"></i>Rekap & Monitoring Evaluasi Tahunan (Tahun {{ $year }})
        </h5>
        <span class="text-muted font-size-sm">
            Skor Delivery, Quality, dan Quantity ditarik dari API QAD; nilai manual QA diunggah via Excel. Verifikasi Manager &amp; pengesahan GM dilakukan pada menu Approval Evaluasi.
        </span>
    </div>

    @can('evaluasi-create')
        <div class="d-flex align-items-center flex-wrap" style="gap: 0.5rem;">
            <button type="button" class="btn btn-sm btn-light-info font-weight-bolder" id="btnSyncAllQad">
                <i class="fas fa-cloud-download-alt mr-1"></i>Fetch QAD Massal
            </button>
            <button type="button" class="btn btn-sm btn-light-success font-weight-bolder" data-toggle="modal"
                data-target="#modalImportQaExcel">
                <i class="fas fa-file-excel mr-1"></i>Upload Nilai Manual
            </button>
        </div>
    @endcan
</div>

@include('admin.evaluasi.partials.annual-table', ['tableMode' => 'monitoring'])
