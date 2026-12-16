@extends('layouts.app', ['title' => 'Evaluasi Vendor'])

@section('breadcrumb', 'Quality Assurance')
@section('step', 'Evaluasi Kinerja')
@section('page_title', 'Evaluasi Kinerja Vendor')
@section('page_desc', 'Manajemen Evaluasi Tahunan Vendor (Sync QAD & Penilaian Manual QA).')

@section('content')
    {{-- Flash container untuk SweetAlert Toast --}}
    <div id="vnd-flash" data-success="{{ session('success') }}" data-error="{{ session('error') }}"
        data-warning="{{ session('warning') }}" data-info="{{ session('info') }}" hidden></div>

    {{-- Executive Summary Stat Cards --}}
    @include('admin.evaluasi.partials.stats')

    {{-- Main Card Container --}}
    <div class="card card-custom shadow-sm border-0 mb-8" style="border-radius: 12px; overflow: hidden;">
        {{-- Card Header & Filter Bar --}}
        <div class="card-header border-0 pt-6 pb-6 bg-white d-flex align-items-center justify-content-between flex-wrap"
            style="min-height: auto;">
            <div class="d-flex align-items-center flex-wrap mr-2 mb-2 mb-md-0">
                <h3 class="card-title align-items-start flex-column mb-0 mr-4">
                    <span class="card-label font-weight-bolder text-dark d-flex align-items-center flex-wrap"
                        style="font-size:1.25rem; gap:0.5rem;">
                        <span><i class="fas fa-award text-primary mr-2"></i>Rekap & Monitoring Evaluasi Tahunan
                            ({{ $year }})</span>
                        <span class="label label-inline label-light-primary font-weight-bolder px-3 py-2">
                            {{ $annualEvaluations->count() }} / {{ $vendors->count() }} Terevaluasi
                        </span>
                    </span>
                    <span class="text-muted font-size-sm mt-1">
                        Skor Delivery, Quality, dan Quantity ditarik dari API QAD; nilai manual QA diunggah via Excel.
                        Verifikasi Manager &amp; pengesahan GM dilakukan pada menu Approval Evaluasi.
                    </span>
                </h3>
            </div>

            <div class="d-flex align-items-center flex-wrap py-1">
                <form method="GET" action="{{ route('admin.evaluasi.index') }}"
                    class="d-flex align-items-center mr-2 mb-1 mb-md-0">
                    <div class="d-flex align-items-center mr-2">
                        <select name="year" class="form-control border-0 selectpicker" onchange="this.form.submit()">
                            @for ($y = date('Y'); $y >= 2024; $y--)
                                <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>Tahun
                                    {{ $y }}</option>
                            @endfor
                        </select>
                    </div>
                </form>

                <div class="d-flex align-items-center pl-2 border-left" style="gap: 0.5rem; height: 36px;">
                    @can('evaluasi-settings')
                        <a href="{{ route('admin.evaluasi.settings') }}" class="btn btn-sm btn-icon btn-light-secondary border"
                            style="width: 36px; height: 36px; border-radius: 8px;" title="Pengaturan Bobot & Threshold">
                            <i class="fas fa-sliders-h text-muted"></i>
                        </a>
                    @endcan

                    @can('evaluasi-create')
                        <form action="{{ route('admin.evaluasi.annual.generate') }}" method="POST"
                            class="d-inline mb-0 js-swal-confirm" data-swal-title="Generate Evaluasi {{ $year }}?"
                            data-swal-text="Kalkulasi evaluasi tahunan {{ $year }} untuk semua vendor?"
                            data-swal-icon="question" data-swal-confirm-text="Ya, Generate"
                            data-swal-confirm-class="btn btn-success font-weight-bold">
                            @csrf
                            <input type="hidden" name="year" value="{{ $year }}">
                            <button type="submit" class="btn btn-sm btn-primary font-weight-bold d-flex align-items-center"
                                style="height: 36px; border-radius: 8px;">
                                <i class="fas fa-sync-alt mr-2"></i> Generate Evaluasi {{ $year }}
                            </button>
                        </form>
                    @endcan
                </div>
            </div>
        </div>

        {{-- Informational Banner: Threshold Kategori & Aksi Data --}}
        <div class="px-6 py-3 bg-light border-top border-bottom d-flex align-items-center justify-content-between flex-wrap"
            style="gap: 0.75rem;">
            <div class="d-flex align-items-center flex-wrap">
                <span class="text-muted font-weight-bold font-size-sm mr-3">
                    <i class="fas fa-layer-group text-muted mr-1"></i> Threshold Kategori:
                </span>
                <span class="vnd-status vnd-status--success mr-2 font-weight-bolder font-size-xs">
                    <i class="fas fa-check-circle mr-1 text-success"></i> BAIK &ge;
                    {{ number_format($settings->threshold_baik, 0) }}
                </span>
                <span class="vnd-status vnd-status--warning mr-2 font-weight-bolder font-size-xs">
                    <i class="fas fa-minus-circle mr-1 text-warning"></i> CUKUP &ge;
                    {{ number_format($settings->threshold_cukup, 0) }}
                </span>
                <span class="vnd-status vnd-status--danger font-weight-bolder font-size-xs">
                    <i class="fas fa-exclamation-circle mr-1 text-danger"></i> KURANG &lt;
                    {{ number_format($settings->threshold_cukup, 0) }}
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

        {{-- Content Area --}}
        <div class="card-body p-4 p-lg-6">
            @include('admin.evaluasi.partials.annual-tab')
        </div>
    </div>

    {{-- Import QA Modal --}}
    @include('admin.evaluasi.partials.modal-import-qa')
@endsection

@include('admin.evaluasi.partials.toast-script')
