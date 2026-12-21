@php
    $tableMode = isset($tableMode) ? $tableMode : 'monitoring';
    $canSyncQad = $tableMode === 'monitoring' && auth()->check() && auth()->user()->can('evaluasi-create');
    $canBulkVerifyManager = $tableMode === 'approval' && auth()->check() && auth()->user()->can('evaluasi-verify-manager');
    $canBulkApproveGm = $tableMode === 'approval' && auth()->check() && auth()->user()->can('evaluasi-approve-gm');
    $canBulkApprove = $canBulkVerifyManager || $canBulkApproveGm;
    $vendorCodesMap = isset($vendorCodes) ? $vendorCodes : [];
    $vendorNamesMap = isset($vendorNames) ? $vendorNames : [];
    $colCount = 6 + ($tableMode === 'approval' ? 1 : 0) + ($canSyncQad ? 1 : 0) + ($canBulkApprove ? 1 : 0);
    if ($canBulkApprove) {
        $nonOrderableTargets = [0, 1, -1];
    } elseif ($tableMode === 'approval' || $canSyncQad) {
        $nonOrderableTargets = [0, -1];
    } else {
        $nonOrderableTargets = [0];
    }
    $defaultOrderCol = $canBulkApprove ? 2 : 1;
    $noColIdx = $canBulkApprove ? 1 : 0;

    if ($tableMode === 'monitoring' && isset($vendors)) {
        $vendorRows = $vendors->map(function ($v) use ($annualEvaluations) {
            return (object) [
                'vendor_id' => $v->id,
                'name' => $v->company_name ?? $v->name,
                'code' => $v->qad_supplier_code ?? null,
                'annual' => $annualEvaluations->get($v->id),
            ];
        });

        $listedIds = $vendors->pluck('id')->all();
        $extraRows = $annualEvaluations
            ->filter(function ($ann) use ($listedIds) {
                return !in_array($ann->vendor_id, $listedIds, true);
            })
            ->map(function ($ann) use ($vendorCodesMap, $vendorNamesMap) {
                return (object) [
                    'vendor_id' => $ann->vendor_id,
                    'name' => $vendorNamesMap[$ann->vendor_id] ?? ($ann->vendor ? $ann->vendor->name : '-'),
                    'code' => $vendorCodesMap[$ann->vendor_id] ?? null,
                    'annual' => $ann,
                ];
            });

        $tableRows = $vendorRows->merge($extraRows)->values();
    } else {
        $tableRows = $annualEvaluations
            ->map(function ($ann) use ($vendorCodesMap, $vendorNamesMap) {
                $vObj = $ann->vendor;
                return (object) [
                    'vendor_id' => $ann->vendor_id,
                    'name' => $vendorNamesMap[$ann->vendor_id] ?? ($vObj ? $vObj->name : '-'),
                    'code' => $vendorCodesMap[$ann->vendor_id] ?? ($vObj ? $vObj->qad_supplier_code ?? null : null),
                    'annual' => $ann,
                ];
            })
            ->values();
    }
@endphp

@if ($canBulkApprove)
    <div class="d-flex align-items-center justify-content-between flex-wrap mb-4 px-4 py-3 bg-light rounded border"
        id="bulkApprovalToolbar" style="gap: 0.75rem;">
        <div class="text-muted font-size-sm">
            <i class="fas fa-check-square text-primary mr-1"></i>
            <span id="bulkSelectedSummary">Pilih satu atau beberapa baris untuk approval massal.</span>
        </div>
        <div class="d-flex align-items-center flex-wrap" style="gap: 0.5rem;">
            @if ($canBulkVerifyManager)
                <form action="{{ route('admin.evaluasi.annual.bulk-verify-manager') }}" method="POST"
                    class="d-inline js-swal-confirm js-bulk-approval-form" data-stage="manager"
                    data-swal-title="Verifikasi Massal (Manager)?"
                    data-swal-text="Verifikasi evaluasi tahunan terpilih sebagai Manager Pengadaan?"
                    data-swal-icon="question" data-swal-confirm-text="Ya, Verifikasi"
                    data-swal-confirm-class="btn btn-primary font-weight-bold">
                    @csrf
                    <div class="js-bulk-ids"></div>
                    <button type="submit" class="btn btn-primary btn-sm font-weight-bold js-bulk-submit"
                        data-stage="manager" disabled>
                        <i class="fas fa-check mr-1"></i> Verifikasi Terpilih (<span
                            class="js-bulk-count" data-stage="manager">0</span>)
                    </button>
                </form>
            @endif
            @if ($canBulkApproveGm)
                <form action="{{ route('admin.evaluasi.annual.bulk-approve-gm') }}" method="POST"
                    class="d-inline js-swal-confirm js-bulk-approval-form" data-stage="gm"
                    data-swal-title="Sahkan Massal (GM)?"
                    data-swal-text="Sahkan evaluasi tahunan terpilih sebagai GM Pengadaan? Laporan akan otomatis terkirim ke vendor."
                    data-swal-icon="question" data-swal-confirm-text="Ya, Sahkan"
                    data-swal-confirm-class="btn btn-success font-weight-bold">
                    @csrf
                    <div class="js-bulk-ids"></div>
                    <button type="submit" class="btn btn-success btn-sm font-weight-bold js-bulk-submit"
                        data-stage="gm" disabled>
                        <i class="fas fa-file-signature mr-1"></i> Sahkan Terpilih (<span
                            class="js-bulk-count" data-stage="gm">0</span>)
                    </button>
                </form>
            @endif
        </div>
    </div>
@endif

<div class="table-responsive">
    <table class="table tbl-vendor table-borderless table-hover w-100" id="tableAnnual">
        <thead>
            <tr>
                @if ($canBulkApprove)
                    <th width="36" class="text-center" style="min-width: 36px;">
                        <label class="checkbox checkbox-single checkbox-primary mb-0" title="Pilih semua yang dapat diproses">
                            <input type="checkbox" id="checkAllApproval">
                            <span></span>
                        </label>
                    </th>
                @endif
                <th width="45" class="text-center" style="min-width: 40px;">No</th>
                <th style="min-width: 220px;">Nama Vendor</th>
                <th class="text-center" style="min-width: 260px;">Rincian Aspek (QAD & QA)</th>
                <th width="95" class="text-center" style="min-width: 85px;">Skor Akhir</th>
                <th width="105" class="text-center" style="min-width: 95px;">Kategori</th>
                <th width="165" class="text-center" style="min-width: 155px;">Status Approval</th>
                @if ($tableMode === 'approval')
                    <th width="150" class="text-center" style="min-width: 140px;">Aksi Approval</th>
                @endif
                @if ($canSyncQad)
                    <th width="125" class="text-center" style="min-width: 120px;">Aksi QAD</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse($tableRows as $row)
                @php
                    $ann = $row->annual;
                    $vName = $row->name;
                    $vCode = $row->code;
                    $initials = collect(array_filter(explode(' ', trim($vName))))
                        ->take(2)
                        ->map(function ($w) {
                            return strtoupper(substr($w, 0, 1));
                        })
                        ->implode('');
                @endphp
                <tr data-vendor-id="{{ $row->vendor_id }}">
                    @if ($canBulkApprove)
                        @php
                            $rowStage = null;
                            if ($ann) {
                                if ($canBulkVerifyManager && $ann->isDraft()) {
                                    $rowStage = 'manager';
                                } elseif ($canBulkApproveGm && $ann->isVerifiedManager()) {
                                    $rowStage = 'gm';
                                }
                            }
                        @endphp
                        <td class="text-center align-middle">
                            @if ($rowStage)
                                <label class="checkbox checkbox-single checkbox-primary mb-0">
                                    <input type="checkbox" class="js-approval-check"
                                        value="{{ $ann->id }}" data-stage="{{ $rowStage }}">
                                    <span></span>
                                </label>
                            @else
                                <span class="text-muted">-</span>
                            @endif
                        </td>
                    @endif
                    <td class="text-center align-middle font-weight-bold text-muted">
                        {{ $loop->iteration }}
                    </td>
                    <td class="align-middle">
                        <div class="d-flex align-items-center">
                            <div class="vnd-avatar mr-3">{{ $initials }}</div>
                            <div>
                                <div class="vnd-vendor-name font-weight-bolder text-dark">{{ $vName }}</div>
                                <div class="d-flex flex-wrap mt-1">
                                    @if (!empty($vCode))
                                        <span class="vnd-vendor-email text-muted font-size-xs">
                                            Supplier Code: {{ $vCode }}
                                        </span>
                                    @else
                                        <span
                                            class="label label-inline label-light-warning font-size-xs font-weight-bold mt-1">
                                            <i class="fas fa-exclamation-circle text-warning mr-1"
                                                style="font-size: 0.68rem;"></i>Kode QAD belum diisi
                                        </span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </td>
                    <td class="text-center align-middle">
                        <div class="d-flex align-items-center justify-content-center flex-wrap mb-1" style="gap: 4px;">
                            <span class="vnd-chip-score" title="Ketepatan Pengiriman (Delivery)">
                                <span class="vnd-chip-lbl">Del</span><span
                                    class="chip-del-val">{{ number_format((float) ($ann ? $ann->delivery_score_avg : 0), 2) }}</span>
                            </span>
                            <span class="vnd-chip-score" title="Kualitas Mutu (Quality)">
                                <span class="vnd-chip-lbl">Qual</span><span
                                    class="chip-qual-val">{{ number_format((float) ($ann ? $ann->quality_score_avg : 0), 2) }}</span>
                            </span>
                            <span class="vnd-chip-score" title="Kesesuaian Jumlah (Quantity)">
                                <span class="vnd-chip-lbl">Qty</span><span
                                    class="chip-qty-val">{{ number_format((float) ($ann ? $ann->quantity_score_avg : 0), 2) }}</span>
                            </span>
                        </div>
                        <div class="d-flex align-items-center justify-content-center flex-wrap" style="gap: 4px;">
                            <span class="vnd-chip-score vnd-chip-score--qa" title="Komplain Mutu (Complain)">
                                <span
                                    class="vnd-chip-lbl">Comp</span>{{ number_format((float) ($ann ? $ann->complain_score_avg : 0), 2) }}
                            </span>
                            <span class="vnd-chip-score vnd-chip-score--qa" title="Material Masuk (Incoming)">
                                <span
                                    class="vnd-chip-lbl">Inc</span>{{ number_format((float) ($ann ? $ann->incoming_material_score_avg : 0), 2) }}
                            </span>
                            <span class="vnd-chip-score vnd-chip-score--qa" title="K3 & Lingkungan (Safety/Env)">
                                <span
                                    class="vnd-chip-lbl">Safe</span>{{ number_format((float) ($ann ? $ann->safety_environment_score_avg : 0), 2) }}
                            </span>
                        </div>
                    </td>
                    <td
                        class="text-center align-middle font-weight-bolder text-primary vnd-score font-size-h6 final-score-cell">
                        {{ number_format((float) ($ann ? $ann->final_score : 0), 2) }}
                    </td>
                    <td class="text-center align-middle category-cell">
                        @if (!$ann)
                            <span class="vnd-status vnd-status--muted">-</span>
                        @elseif ($ann->category == 'BAIK')
                            <span class="vnd-status vnd-status--success">BAIK</span>
                        @elseif($ann->category == 'CUKUP')
                            <span class="vnd-status vnd-status--warning">CUKUP</span>
                        @else
                            <span class="vnd-status vnd-status--danger">KURANG</span>
                        @endif
                    </td>
                    <td class="text-center align-middle status-cell">
                        @if (!$ann)
                            <span class="vnd-status vnd-status--muted">
                                <i class="far fa-clock text-muted"></i> Belum Dievaluasi
                            </span>
                        @elseif ($ann->status == 'approved')
                            <span class="vnd-status vnd-status--success" title="Disahkan oleh GM Pengadaan">
                                <i class="fas fa-check-circle text-success"></i> Disahkan (GM)
                            </span>
                            @if ($ann->gmApprover || $ann->approver)
                                <div class="d-inline-flex align-items-center justify-content-center text-muted font-size-xs mt-1"
                                    style="gap: 4px;"
                                    title="{{ optional($ann->gmApprover)->name ?: optional($ann->approver)->name }}">
                                    <i class="fas fa-user-check text-success" style="font-size: 0.68rem;"></i>
                                    <span>{{ \Illuminate\Support\Str::limit(optional($ann->gmApprover)->name ?: optional($ann->approver)->name, 16) }}</span>
                                </div>
                            @endif
                            <div class="text-muted font-size-xs mt-0.5">
                                {{ ($ann->gm_approved_at ?: $ann->approved_at) ? ($ann->gm_approved_at ?: $ann->approved_at)->format('d/m/Y H:i') : '' }}
                            </div>
                        @elseif ($ann->status == 'verified_manager')
                            <span class="vnd-status vnd-status--primary"
                                title="Diverifikasi Manager Pengadaan - Menunggu GM">
                                <i class="fas fa-check text-primary"></i> Verified (Mgr)
                            </span>
                            @if ($ann->managerApprover)
                                <div class="d-inline-flex align-items-center justify-content-center text-muted font-size-xs mt-1"
                                    style="gap: 4px;" title="{{ $ann->managerApprover->name }}">
                                    <i class="fas fa-user-check text-primary" style="font-size: 0.68rem;"></i>
                                    <span>{{ \Illuminate\Support\Str::limit($ann->managerApprover->name, 16) }}</span>
                                </div>
                            @endif
                            <div class="d-inline-flex align-items-center justify-content-center text-warning font-weight-bold font-size-xs mt-1"
                                style="gap: 4px;">
                                <i class="fas fa-hourglass-half text-warning" style="font-size: 0.68rem;"></i>
                                <span>Menunggu GM</span>
                            </div>
                        @else
                            <span class="vnd-status vnd-status--warning">
                                <i class="fas fa-clock text-warning"></i> Menunggu Mgr
                            </span>
                            <div class="text-muted font-size-xs mt-1">Belum diverifikasi</div>
                        @endif
                    </td>
                    @if ($tableMode === 'approval')
                        <td class="text-center align-middle">
                            @if ($ann)
                                @if ($ann->status == 'approved')
                                    <span class="vnd-status vnd-status--success">
                                        <i class="fas fa-check-circle text-success"></i> Disahkan
                                    </span>
                                @elseif ($ann->status == 'verified_manager')
                                    @can('evaluasi-approve-gm')
                                        <form action="{{ route('admin.evaluasi.annual.approve-gm', $ann->id) }}"
                                            method="POST" class="d-inline js-swal-confirm"
                                            data-swal-title="Sahkan Evaluasi (GM)?"
                                            data-swal-text="Sahkan (Final Approve) evaluasi tahunan vendor {{ $vName }} sebagai GM Pengadaan? Laporan akan otomatis terkirim ke vendor."
                                            data-swal-icon="question" data-swal-confirm-text="Ya, Sahkan"
                                            data-swal-confirm-class="btn btn-success font-weight-bold">
                                            @csrf
                                            <button type="submit"
                                                class="vnd-btn-detail vnd-btn-detail--success font-weight-bold text-nowrap">
                                                <i class="fas fa-file-signature text-success"></i> Sahkan (GM)
                                            </button>
                                        </form>
                                    @else
                                        <span class="vnd-status vnd-status--warning"
                                            title="Menunggu persetujuan GM Pengadaan">
                                            <i class="fas fa-hourglass-half text-warning"></i> Menunggu GM
                                        </span>
                                    @endcan
                                @else
                                    @can('evaluasi-verify-manager')
                                        <form action="{{ route('admin.evaluasi.annual.verify-manager', $ann->id) }}"
                                            method="POST" class="d-inline js-swal-confirm"
                                            data-swal-title="Verifikasi Evaluasi (Manager)?"
                                            data-swal-text="Verifikasi evaluasi tahunan vendor {{ $vName }} sebagai Manager Pengadaan?"
                                            data-swal-icon="question" data-swal-confirm-text="Ya, Verifikasi"
                                            data-swal-confirm-class="btn btn-primary font-weight-bold">
                                            @csrf
                                            <button type="submit" class="vnd-btn-detail font-weight-bold text-nowrap">
                                                <i class="fas fa-check text-primary"></i> Verifikasi (Mgr)
                                            </button>
                                        </form>
                                    @else
                                        <span class="vnd-status vnd-status--muted"
                                            title="Menunggu verifikasi Manager Pengadaan">
                                            <i class="fas fa-clock text-muted"></i> Menunggu Mgr
                                        </span>
                                    @endcan
                                @endif
                            @else
                                <span class="text-muted font-size-sm">-</span>
                            @endif
                        </td>
                    @endif
                    @if ($canSyncQad)
                        <td class="text-center align-middle">
                            <button type="button"
                                class="vnd-btn-detail font-weight-bold text-nowrap btn-fetch-single-qad"
                                data-vendor-id="{{ $row->vendor_id }}"
                                data-has-qad-code="{{ !empty($vCode) ? '1' : '0' }}"
                                title="{{ empty($vCode) ? 'Vendor belum memiliki QAD Supplier Code' : 'Tarik skor Delivery, Quality, Quantity dari API QAD' }}">
                                <i class="fas fa-sync-alt text-primary"></i> Fetch QAD
                            </button>
                        </td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $colCount }}" class="p-0">
                        <div class="vnd-empty py-8 text-center">
                            <div class="vnd-empty-icon mb-2"><i class="fas fa-award text-muted"
                                    style="font-size: 2.5rem;"></i></div>
                            @if ($tableMode === 'approval')
                                <div class="vnd-empty-title font-weight-bold text-dark font-size-h6">Belum Ada Data
                                    Approval Evaluasi {{ $year }}</div>
                                <div class="vnd-empty-sub text-muted font-size-sm">Belum ada laporan evaluasi tahunan
                                    yang perlu ditinjau pada filter ini.
                                </div>
                            @else
                                <div class="vnd-empty-title font-weight-bold text-dark font-size-h6">Belum Ada Vendor
                                    Approved</div>
                                <div class="vnd-empty-sub text-muted font-size-sm">Belum ada vendor berstatus Approved
                                    yang tersedia untuk evaluasi tahun {{ $year }}.
                                </div>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>

@push('scripts')
    <script>
        $(document).ready(function() {
            var dtAnnual = null;
            if ($('#tableAnnual').length && $('#tableAnnual tbody tr').find('.vnd-empty').length === 0) {
                dtAnnual = $('#tableAnnual').DataTable({
                    autoWidth: false,
                    responsive: true,
                    paging: true,
                    pageLength: 25,
                    lengthMenu: [
                        [10, 25, 50, 100, -1],
                        [10, 25, 50, 100, "Semua"]
                    ],
                    order: [
                        [{{ $defaultOrderCol }}, 'asc']
                    ],
                    columnDefs: [{
                            targets: {!! json_encode($nonOrderableTargets) !!},
                            orderable: false
                        },
                        {
                            targets: [{{ $noColIdx }}],
                            width: '40px'
                        }
                    ],
                    dom: '<"d-flex justify-content-between align-items-center mb-4 flex-wrap"lf>rtip',
                });
            }

            setTimeout(function() {
                if (dtAnnual) {
                    dtAnnual.columns.adjust();
                }
                $('#tableAnnual_filter input').addClass('form-control form-control-sm');
                $('#tableAnnual_length select').addClass(
                    'custom-select custom-select-sm form-control form-control-sm');
            }, 100);

            @if ($canBulkApprove)
                function getApprovalCheckboxes(onlyApplied) {
                    if (dtAnnual) {
                        return dtAnnual.$('.js-approval-check', onlyApplied ? { search: 'applied' } : undefined);
                    }
                    return $('.js-approval-check');
                }

                function refreshBulkApprovalState() {
                    var allChecks = getApprovalCheckboxes(false);
                    var mgrCount = 0;
                    var gmCount = 0;
                    var checkedTotal = 0;

                    allChecks.each(function() {
                        if (this.checked) {
                            checkedTotal++;
                            if ($(this).data('stage') === 'manager') mgrCount++;
                            if ($(this).data('stage') === 'gm') gmCount++;
                        }
                    });

                    $('.js-bulk-count[data-stage="manager"]').text(mgrCount);
                    $('.js-bulk-submit[data-stage="manager"]').prop('disabled', mgrCount === 0);

                    $('.js-bulk-count[data-stage="gm"]').text(gmCount);
                    $('.js-bulk-submit[data-stage="gm"]').prop('disabled', gmCount === 0);

                    if (checkedTotal > 0) {
                        $('#bulkSelectedSummary').html('<strong>' + checkedTotal + '</strong> evaluasi dipilih.');
                    } else {
                        $('#bulkSelectedSummary').text('Pilih satu atau beberapa baris untuk approval massal.');
                    }

                    var appliedChecks = getApprovalCheckboxes(true);
                    var appliedChecked = 0;
                    appliedChecks.each(function() {
                        if (this.checked) appliedChecked++;
                    });
                    var checkAllEl = document.getElementById('checkAllApproval');
                    if (checkAllEl) {
                        checkAllEl.checked = appliedChecks.length > 0 && appliedChecked === appliedChecks.length;
                        checkAllEl.indeterminate = appliedChecked > 0 && appliedChecked < appliedChecks.length;
                    }
                }

                $('#checkAllApproval').on('change', function() {
                    var isChecked = this.checked;
                    getApprovalCheckboxes(true).each(function() {
                        this.checked = isChecked;
                    });
                    refreshBulkApprovalState();
                });

                $(document).on('change', '.js-approval-check', function() {
                    refreshBulkApprovalState();
                });

                $(document).on('click', '.js-bulk-submit', function() {
                    var stage = $(this).data('stage');
                    var form = $(this).closest('form');
                    var container = form.find('.js-bulk-ids').empty();
                    var selectedIds = [];

                    getApprovalCheckboxes(false).each(function() {
                        if (this.checked && $(this).data('stage') === stage) {
                            selectedIds.push(this.value);
                            container.append('<input type="hidden" name="ids[]" value="' + this.value + '">');
                        }
                    });

                    if (stage === 'manager') {
                        form.attr('data-swal-text', 'Verifikasi ' + selectedIds.length + ' evaluasi tahunan terpilih sebagai Manager Pengadaan?');
                    } else {
                        form.attr('data-swal-text', 'Sahkan ' + selectedIds.length + ' evaluasi tahunan terpilih sebagai GM Pengadaan? Laporan akan otomatis terkirim ke vendor.');
                    }
                });

                refreshBulkApprovalState();
            @endif

            @if ($canSyncQad)
                function applySyncedRow(row, annual) {
                    if (!annual) return;
                    row.find('.chip-del-val').text(parseFloat(annual.delivery_score_avg || 0).toFixed(2));
                    row.find('.chip-qual-val').text(parseFloat(annual.quality_score_avg || 0).toFixed(2));
                    row.find('.chip-qty-val').text(parseFloat(annual.quantity_score_avg || 0).toFixed(2));
                    row.find('.final-score-cell').text(parseFloat(annual.final_score || 0).toFixed(2));

                    var catCell = row.find('.category-cell');
                    if (annual.category === 'BAIK') {
                        catCell.html('<span class="vnd-status vnd-status--success">BAIK</span>');
                    } else if (annual.category === 'CUKUP') {
                        catCell.html('<span class="vnd-status vnd-status--warning">CUKUP</span>');
                    } else if (annual.category === 'KURANG') {
                        catCell.html('<span class="vnd-status vnd-status--danger">KURANG</span>');
                    }

                    var statusCell = row.find('.status-cell');
                    if (statusCell.text().trim() === 'Belum Dievaluasi') {
                        statusCell.html(
                            '<span class="vnd-status vnd-status--warning">' +
                            '<i class="fas fa-clock text-warning"></i> Menunggu Mgr</span>' +
                            '<div class="text-muted font-size-xs mt-1">Belum diverifikasi</div>'
                        );
                    }
                }

                function syncVendorQad(vendorId, row, callbacks) {
                    $.ajax({
                        url: "{{ route('admin.evaluasi.fetch-qad') }}",
                        type: "POST",
                        data: {
                            _token: "{{ csrf_token() }}",
                            vendor_id: vendorId,
                            year: "{{ $year }}"
                        },
                        success: function(response) {
                            if (response.success) {
                                applySyncedRow(row, response.annual);
                            }
                            if (callbacks && callbacks.onSuccess) callbacks.onSuccess(response);
                        },
                        error: function(xhr) {
                            if (callbacks && callbacks.onError) callbacks.onError(xhr);
                        },
                        complete: function() {
                            if (callbacks && callbacks.onComplete) callbacks.onComplete();
                        }
                    });
                }

                // Single Fetch QAD via AJAX
                $(document).on('click', '.btn-fetch-single-qad', function() {
                    var btn = $(this);
                    var row = btn.closest('tr');

                    btn.prop('disabled', true).html(
                        '<i class="fas fa-spinner fa-spin mr-1"></i> Syncing...');

                    syncVendorQad(btn.data('vendor-id'), row, {
                        onSuccess: function(response) {
                            if (response.success && typeof window.showToast === 'function') {
                                window.showToast('success', 'Sukses', response.message ||
                                    'Data QAD vendor berhasil ditarik.');
                            }
                        },
                        onError: function(xhr) {
                            var msg = (xhr.responseJSON && xhr.responseJSON.message) ?
                                xhr.responseJSON.message :
                                'Gagal menarik data QAD vendor.';
                            if (typeof window.showToast === 'function') {
                                window.showToast('error', 'Gagal', msg);
                            }
                        },
                        onComplete: function() {
                            btn.prop('disabled', false).html(
                                '<i class="fas fa-sync-alt text-primary"></i> Fetch QAD');
                        }
                    });
                });

                // Fetch All QAD (berurutan agar aman untuk API, skip vendor tanpa QAD code)
                $('#btnSyncAllQad').on('click', function() {
                    var allBtns = dtAnnual ? dtAnnual.$('.btn-fetch-single-qad') : $(
                        '.btn-fetch-single-qad');
                    if (allBtns.length === 0) return;

                    var queue = [];
                    var skippedCount = 0;
                    allBtns.each(function() {
                        var b = $(this);
                        if (String(b.data('has-qad-code')) === '1') {
                            queue.push(b);
                        } else {
                            skippedCount++;
                        }
                    });

                    if (queue.length === 0) {
                        if (typeof window.showToast === 'function') {
                            window.showToast('warning', 'Peringatan',
                                'Tidak ada vendor dengan QAD Supplier Code untuk disinkronkan.');
                        }
                        return;
                    }

                    var btnAll = $(this);
                    btnAll.prop('disabled', true);

                    var idx = 0;
                    var successCount = 0;
                    var failCount = 0;

                    function processNext() {
                        if (idx >= queue.length) {
                            btnAll.prop('disabled', false).html(
                                '<i class="fas fa-cloud-download-alt mr-1"></i>Fetch QAD Massal');
                            if (typeof window.showToast === 'function') {
                                var summary = successCount + ' vendor berhasil disinkronkan';
                                if (skippedCount > 0) summary += ', ' + skippedCount +
                                    ' dilewati (tanpa kode QAD)';
                                if (failCount > 0) summary += ', ' + failCount + ' gagal';
                                window.showToast(failCount > 0 && successCount === 0 ? 'error' : 'success',
                                    'Selesai', summary + '.');
                            }
                            return;
                        }

                        var singleBtn = queue[idx];
                        btnAll.html('<i class="fas fa-spinner fa-spin mr-1"></i> Sync ' + (idx + 1) + '/' +
                            queue.length + '...');

                        syncVendorQad(singleBtn.data('vendor-id'), singleBtn.closest('tr'), {
                            onSuccess: function(response) {
                                if (response.success) successCount++;
                                else failCount++;
                            },
                            onError: function() {
                                failCount++;
                            },
                            onComplete: function() {
                                idx++;
                                processNext();
                            }
                        });
                    }

                    processNext();
                });
            @endif
        });
    </script>
@endpush
