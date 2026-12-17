@extends('layouts.app', ['title' => 'Audit Vendor'])

@section('breadcrumb', 'Quality Assurance')
@section('step', 'Audit Vendor')
@section('page_title', 'Audit Vendor - On Desk & On Site')
@section('page_desc',
    'Pantau proses audit vendor berdasarkan hasil risk assessment (Medium = On Desk, High = On
    Site).')

    @php
        $typeOptions = [
            'all' => 'Semua Tipe',
            'on_desk' => 'On Desk',
            'on_site' => 'On Site',
        ];
        $typeMap = [
            'on_desk' => ['class' => 'vnd-tag--on-desk', 'label' => 'ON DESK'],
            'on_site' => ['class' => 'vnd-tag--on-site', 'label' => 'ON SITE'],
        ];
    @endphp

@section('content')
    <div id="vnd-flash" data-success="{{ session('success') }}" data-error="{{ session('error') }}"
        data-warning="{{ session('warning') }}" data-info="{{ session('info') }}" hidden></div>

    @if (isset($pendingApplications) && $pendingApplications->isNotEmpty())
        <div class="alert alert-custom alert-light-primary fade show mb-6 p-4 d-flex align-items-center justify-content-between flex-wrap"
            role="alert" style="border-radius: 10px; border: 1px solid rgba(0, 93, 182, 0.2);">
            <div class="d-flex align-items-center">
                <div class="alert-icon mr-3"><i class="flaticon2-hourglass text-primary" style="font-size: 1.5rem;"></i>
                </div>
                <div class="alert-text">
                    <span class="font-weight-bolder text-dark" style="font-size: 1rem;">Antrean Penjadwalan Audit
                        ({{ $pendingApplications->count() }})</span>
                    <div class="text-muted font-size-sm">Terdapat vendor yang telah selesai penilaian risiko dan siap
                        dibuatkan jadwal audit.</div>
                </div>
            </div>
            <div class="mt-2 mt-md-0">
                <a href="{{ route('qa.risk-assessment.index', ['status' => 'audit_required']) }}"
                    class="btn btn-primary btn-sm font-weight-bolder px-4">
                    <i class="flaticon2-add-1 mr-1" style="font-size: 0.75rem;"></i> Lihat Antrean &amp; Buat Audit
                </a>
            </div>
        </div>
    @endif

    {{-- Stat Cards --}}
    <div class="row mb-6">
        <x-dash-card :value="$countByStatus['scheduled'] ?? 0" label="Baru Terjadwal" icon="flaticon2-hourglass" type="primary" />
        <x-dash-card :value="$countByStatus['in_progress'] ?? 0" label="Berjalan" icon="flaticon2-refresh" type="info" />
        <x-dash-card :value="$countByStatus['need_revision'] ?? 0" label="Perlu Revisi" icon="flaticon-warning" type="warning" />
        <x-dash-card :value="$countByStatus['completed'] ?? 0" label="Selesai" icon="flaticon2-check-mark" type="success" />
    </div>

    {{-- Main Card --}}
    <div class="vnd-card">
        <div class="vnd-card-head">
            <div>
                <div class="vnd-card-title">
                    <span class="vnd-card-title-dot"></span>
                    Daftar Audit Vendor
                </div>
                <div class="mt-1">
                    <span class="vnd-tag vnd-tag--on-desk">On Desk: Medium Risk</span>
                    <span class="vnd-tag vnd-tag--on-site">On Site: High Risk</span>
                </div>
            </div>

            <form method="GET" action="{{ route('qa.audit.index') }}" class="vnd-filter">
                {{-- <div class="form-input" style="width:200px;">
                    <input type="text" name="q" value="{{ $search }}" class="form-control form-control-sm"
                        placeholder="No permohonan / vendor...">
                </div> --}}
                <select name="type" class="selectpicker" data-width="130px">
                    @foreach ($typeOptions as $value => $label)
                        <option value="{{ $value }}" {{ $type === $value ? 'selected' : '' }}>{{ $label }}
                        </option>
                    @endforeach
                </select>
                <select name="status" class="selectpicker" data-width="240px">
                    @foreach ($statusOptions as $value => $label)
                        <option value="{{ $value }}" {{ $status === $value ? 'selected' : '' }}>
                            {{ $label }}</option>
                    @endforeach
                </select>
                <button type="submit" class="vnd-btn-filter">
                    <i class="fas fa-filter mr-1" style="font-size:.7rem;"></i> Filter
                </button>
                <a href="{{ route('qa.audit.index') }}" class="vnd-btn-reset">Reset</a>
            </form>
        </div>

        <div class="card-body p-0 px-4 pt-5 pb-6">
            <table id="tbl-audit" class="table tbl-vendor table-borderless" style="width:100%">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>No Permohonan</th>
                        <th>Vendor</th>
                        <th>Tipe Audit</th>
                        <th>Status</th>
                        <th>Hasil Audit</th>
                        <th>Progress</th>
                        <th>Update</th>
                        <th class="text-right no-sort">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($audits as $audit)
                        @php
                            $vendorName =
                                optional(optional($audit->application)->general)->nama_perusahaan ??
                                (optional(optional($audit->application)->user)->name ?? '—');
                            $typeInfo = $typeMap[$audit->audit_type] ?? [
                                'class' => 'vnd-tag--muted',
                                'label' => strtoupper($audit->audit_type),
                            ];
                            $progress = $audit->progressPercent();
                        @endphp
                        <tr>
                            <td class="vnd-cell-muted">{{ $audits->firstItem() + $loop->index }}</td>
                            <td><span
                                    class="vnd-appnum">{{ optional($audit->application)->application_number ?? '—' }}</span>
                            </td>
                            <td>
                                <div class="vnd-vendor-name">{{ $vendorName }}</div>
                                <div class="vnd-vendor-email">
                                    {{ optional(optional($audit->application)->user)->email ?? '—' }}</div>
                            </td>
                            <td><span class="vnd-tag {{ $typeInfo['class'] }}">{{ $typeInfo['label'] }}</span></td>
                            <td>
                                <span class="vnd-status vnd-status--{{ $audit->status }}">
                                    {{ str_replace('_', ' ', strtoupper($audit->status)) }}
                                </span>
                            </td>
                            <td>
                                @php
                                    $cat = $audit->audit_result_category;
                                    $catBadgeMap = [
                                        'terekomendasi' => [
                                            'class' => 'badge-light-success text-success',
                                            'label' => 'TEREKOMENDASI',
                                        ],
                                        'tdk_rekomendasi' => [
                                            'class' => 'badge-light-danger text-danger',
                                            'label' => 'TIDAK REKOMENDASI',
                                        ],
                                        'on_hold' => [
                                            'class' => 'badge-light-warning text-warning',
                                            'label' => 'ON HOLD',
                                        ],
                                    ];
                                    $catBadge = $catBadgeMap[$cat] ?? null;
                                @endphp
                                @if ($catBadge)
                                    <span
                                        class="badge {{ $catBadge['class'] }} font-weight-bolder">{{ $catBadge['label'] }}</span>
                                    @if ($audit->managerApprover)
                                        <div class="font-size-xs text-muted mt-1">
                                            <i
                                                class="fas fa-check-double text-success icon-sm mr-1"></i>{{ $audit->managerApprover->name }}
                                        </div>
                                    @endif
                                @else
                                    <span class="text-muted font-size-xs">—</span>
                                @endif
                            </td>
                            <td>
                                <div class="vnd-progress">
                                    <div class="vnd-progress-bar" style="width: {{ $progress }}%"></div>
                                    <span class="vnd-progress-text">{{ $progress }}%</span>
                                </div>
                            </td>
                            <td class="vnd-cell-muted">{{ optional($audit->updated_at)->diffForHumans() ?? '—' }}</td>
                            <td class="text-right">
                                <a href="{{ route('qa.audit.show', $audit->id) }}" class="vnd-btn-detail">
                                    <i class="fas fa-eye text-primary icon-sm"></i> Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9">
                                <div class="vnd-empty">
                                    <i class="fas fa-search"
                                        style="font-size: 2.2rem; color: #b5b5c3; margin-bottom: 12px; display: inline-block;"></i>
                                    <div class="vnd-empty-title">
                                        {{ $status === 'active' ? 'Tidak ada antrean audit aktif' : 'Tidak ada data audit' }}
                                    </div>
                                    <div class="vnd-empty-sub">
                                        {{ $status === 'active' ? 'Semua audit telah selesai diproses atau coba ubah filter status.' : 'Data audit akan muncul setelah penilaian risiko menghasilkan Medium atau High.' }}
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        $(function() {
            // Flash toast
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
                        Swal.fire({
                            icon: m.icon,
                            title: m.title,
                            html: v,
                            toast: true,
                            position: 'top-end',
                            showConfirmButton: false,
                            timer: 3500,
                            timerProgressBar: true
                        });
                    }
                });
            })();

            $('#tbl-audit').DataTable({
                scrollY: '65vh',
                scrollCollapse: true,
                scrollX: true,
                paging: true,
                dom: '<"d-flex justify-content-between align-items-center mb-4"lf>rtip',
            });

            $('select[name="status"], select[name="type"]').on('change', function() {
                $(this).closest('form').submit();
            });
        });
    </script>
@endpush
