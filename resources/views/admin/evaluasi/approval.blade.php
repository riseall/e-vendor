@extends('layouts.app', ['title' => 'Approval Evaluasi Vendor'])

@section('breadcrumb', 'Manajemen Vendor')
@section('step', 'Approval Evaluasi')
@section('page_title', 'Approval Evaluasi Tahunan Vendor')
@section('page_desc', 'Verifikasi Manager Pengadaan dan Pengesahan Akhir General Manager untuk laporan evaluasi tahunan vendor.')

@section('content')
    {{-- Flash container untuk SweetAlert Toast --}}
    <div id="vnd-flash" data-success="{{ session('success') }}" data-error="{{ session('error') }}"
        data-warning="{{ session('warning') }}" data-info="{{ session('info') }}" hidden></div>

    {{-- Summary Stat Cards --}}
    <div class="row mb-6">
        <x-dash-card :value="$totalEvaluations" label="Total Evaluasi ({{ $year }})" icon="fas fa-clipboard-list" type="primary" />
        <x-dash-card :value="$pendingManagerCount" label="Menunggu Verifikasi Mgr" icon="fas fa-hourglass-half" type="warning" />
        <x-dash-card :value="$pendingGmCount" label="Menunggu Pengesahan GM" icon="fas fa-user-tie" type="info" />
        <x-dash-card :value="$approvedCount" label="Sudah Disahkan GM" icon="fas fa-check-double" type="success" />
    </div>

    {{-- Main Card Container --}}
    <div class="card card-custom shadow-sm border-0 mb-8" style="border-radius: 12px; overflow: hidden;">
        <div class="card-header border-0 pt-6 pb-6 bg-white d-flex align-items-center justify-content-between flex-wrap"
            style="min-height: auto;">
            <div class="d-flex align-items-center flex-wrap mr-2 mb-2 mb-md-0">
                <h3 class="card-title align-items-start flex-column mb-0">
                    <span class="card-label font-weight-bolder text-dark" style="font-size:1.3rem;">
                        <i class="fas fa-file-signature text-primary mr-2"></i>Daftar Approval Evaluasi ({{ $year }})
                    </span>
                    <span class="text-muted font-size-sm mt-1">
                        Laporan evaluasi otomatis terkirim ke vendor setelah disahkan GM Pengadaan.
                    </span>
                </h3>
            </div>

            <div class="d-flex align-items-center py-1">
                <form method="GET" action="{{ route('admin.evaluasi.approval.index') }}"
                    class="d-flex align-items-center flex-wrap flex-sm-nowrap" style="gap: 0.5rem;">
                    <select name="year" class="selectpicker" data-width="135px"
                        onchange="this.form.submit()">
                        @for ($y = date('Y'); $y >= 2024; $y--)
                            <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>Tahun {{ $y }}</option>
                        @endfor
                    </select>

                    <select name="status" class="selectpicker" data-width="190px"
                        onchange="this.form.submit()">
                        <option value="all" {{ $statusFilter === 'all' ? 'selected' : '' }}>Semua Status</option>
                        <option value="draft" {{ $statusFilter === 'draft' ? 'selected' : '' }}>Menunggu Manager</option>
                        <option value="verified_manager" {{ $statusFilter === 'verified_manager' ? 'selected' : '' }}>Menunggu GM</option>
                        <option value="approved" {{ $statusFilter === 'approved' ? 'selected' : '' }}>Disahkan GM</option>
                    </select>
                </form>
            </div>
        </div>

        {{-- Informational Banner: Threshold Kategori --}}
        <div class="px-6 py-3 bg-light border-top border-bottom d-flex align-items-center justify-content-between flex-wrap" style="gap: 0.75rem;">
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
        </div>

        <div class="card-body p-4 p-lg-6">
            @include('admin.evaluasi.partials.annual-table', ['tableMode' => 'approval'])
        </div>
    </div>
@endsection

@include('admin.evaluasi.partials.toast-script')
