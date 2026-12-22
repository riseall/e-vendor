        {{-- ==================== ON DESK ==================== --}}
        @php
            $payload = $audit->questionnaire_payload ?? [];
            $groupedQuestions = isset($questions) ? collect($questions)->groupBy('section') : collect();
        @endphp
        <div class="card card-custom mb-5"
            style="border-radius:var(--radius-lg);box-shadow:var(--shadow-md);border:none;">
            <div
                class="card-header border-bottom-0 pt-6 pb-0 d-flex flex-wrap align-items-center justify-content-between">
                <div class="card-title">
                    <span class="card-icon">
                        <i class="flaticon2-list-3" style="color:var(--brand-primary);"></i>
                    </span>
                    <h5 class="card-label font-weight-bolder" style="color:var(--text-primary);">Verifikasi Jawaban
                        Questionnaire</h5>
                </div>
                @if (!empty($payload) && $groupedQuestions->isNotEmpty())
                    <div class="card-toolbar d-flex align-items-center" style="gap:.5rem;">
                        {{-- <a href="{{ route('qa.audit.questionnaire.download', $audit->id) }}"
                            class="vnd-btn-detail vnd-btn-detail--success font-weight-bold">
                            <i class="fas fa-file-excel mr-1"></i> Download Excel
                        </a> --}}
                        <button type="button" data-url="{{ route('qa.audit.questionnaire.print', $audit->id) }}"
                            class="vnd-btn-detail vnd-btn-detail--danger font-weight-bold js-print-questionnaire-modal">
                            <i class="fas fa-print mr-1"></i> Cetak / PDF
                        </button>
                    </div>
                @endif
            </div>

            <div class="card-body pt-3">
                {{-- Status Alerts --}}
                @php
                    $revNotes = array_values(array_filter((array) ($audit->questionnaire_revision_notes ?? [])));
                    $hasNotes = !empty($revNotes) || !empty($audit->summary);
                    $isNeedRevision = $audit->status === \App\Models\VendorAudit::STATUS_NEED_REVISION;
                @endphp
                @if ($isNeedRevision || ($audit->status === \App\Models\VendorAudit::STATUS_QUESTIONNAIRE_SUBMITTED && $hasNotes))
                    <div class="alert alert-custom {{ $isNeedRevision ? 'alert-light-warning' : 'alert-light-info' }} mb-5"
                        role="alert">
                        <div class="alert-icon"><i
                                class="{{ $isNeedRevision ? 'flaticon-warning' : 'flaticon-info' }}"></i></div>
                        <div class="alert-text">
                            @if ($isNeedRevision)
                                <strong>Questionnaire dikembalikan ke vendor untuk revisi.</strong>
                            @elseif (!empty($revNotes))
                                <strong>Catatan Revisi Sebelumnya:</strong>
                            @else
                                <strong>Catatan QA:</strong>
                            @endif
                            @if (!empty($revNotes))
                                <ul class="mb-0 mt-2 pl-5">
                                    @foreach ($revNotes as $note)
                                        <li>{{ $note }}</li>
                                    @endforeach
                                </ul>
                            @endif
                            @if (!empty($audit->summary))
                                <div class="mt-2">
                                    <strong>Catatan Umum:</strong> {!! nl2br(e($audit->summary)) !!}
                                </div>
                            @endif
                        </div>
                    </div>
                @elseif ($audit->status === \App\Models\VendorAudit::STATUS_PENDING_MANAGER)
                    <div class="alert alert-custom alert-light-primary mb-5" role="alert">
                        <div class="alert-icon"><i class="fas fa-user-clock text-primary"></i></div>
                        <div class="alert-text">
                            <strong>Menunggu Persetujuan Manager:</strong> Verifikasi QA selesai dengan rekomendasi
                            <strong>{{ strtoupper(str_replace('_', ' ', $audit->audit_result_category ?: 'terekomendasi')) }}</strong>.
                            @if (!empty($audit->summary))
                                <div class="mt-2"><strong>Catatan QA:</strong> {!! nl2br(e($audit->summary)) !!}</div>
                            @endif
                        </div>
                    </div>
                @elseif ($audit->status === \App\Models\VendorAudit::STATUS_COMPLETED)
                    <div class="alert alert-custom alert-light-success mb-5" role="alert">
                        <div class="alert-icon"><i class="flaticon2-check-mark"></i></div>
                        <div class="alert-text">
                            <div>Questionnaire disetujui. Status vendor: <strong>APPROVED</strong>.</div>
                            @if (!empty($audit->summary))
                                <div class="mt-2"><strong>Catatan QA:</strong> {!! nl2br(e($audit->summary)) !!}</div>
                            @endif
                            @if ($audit->managerApprover)
                                <div class="mt-1 font-size-sm">
                                    <strong>Disetujui Manager:</strong> {{ $audit->managerApprover->name }}
                                    &middot; {{ optional($audit->manager_approved_at)->format('d/m/Y H:i') }}
                                    @if ($audit->manager_note)
                                        <div class="mt-1"><strong>Catatan Manager:</strong> {!! nl2br(e($audit->manager_note)) !!}
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                @elseif ($audit->status === \App\Models\VendorAudit::STATUS_REJECTED)
                    <div class="alert alert-custom alert-light-danger mb-5" role="alert">
                        <div class="alert-icon"><i class="flaticon2-cross"></i></div>
                        <div class="alert-text">
                            <div>Vendor ditolak.</div>
                            @if (!empty($audit->summary))
                                <div class="mt-2"><strong>Catatan QA:</strong> {!! nl2br(e($audit->summary)) !!}</div>
                            @endif
                            @if ($audit->managerApprover && $audit->manager_note)
                                <div class="mt-1"><strong>Catatan Manager
                                        ({{ $audit->managerApprover->name }}):</strong> {!! nl2br(e($audit->manager_note)) !!}</div>
                            @endif
                        </div>
                    </div>
                @endif

                @if (isset($revisionHistory) && $revisionHistory->isNotEmpty())
                    <div class="mb-5 p-4 rounded" style="background:#fffbeb; border:1px solid #fde68a;">
                        <div class="font-weight-bolder text-dark mb-2 font-size-sm">
                            <i class="fas fa-history text-warning mr-1"></i> Riwayat Revisi &amp; Catatan Sebelumnya
                            ({{ $revisionHistory->count() }})
                        </div>
                        <ul class="list-unstyled mb-0 font-size-sm">
                            @foreach ($revisionHistory as $rev)
                                @php $notes = $rev->metadata['notes'] ?? []; @endphp
                                <li class="mb-2 pb-2 {{ !$loop->last ? 'border-bottom' : '' }}">
                                    <div class="text-muted font-size-xs mb-1">
                                        <strong>{{ optional($rev->user)->name ?: 'Sistem' }}</strong>
                                        &middot; {{ optional($rev->created_at)->format('d/m/Y H:i') }}
                                        &middot;
                                        {{ $rev->action === 'audit_manager_rejected' ? 'Dikembalikan Manager' : 'Revisi QA ke Vendor' }}
                                    </div>
                                    @if (!empty($notes))
                                        <ul class="mb-0 pl-4 text-dark">
                                            @foreach ((array) $notes as $n)
                                                <li>{{ $n }}</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Questionnaire Table --}}

                @if (empty($payload) || $groupedQuestions->isEmpty())
                    <div class="alert alert-custom alert-light-warning mb-5" role="alert">
                        <div class="alert-icon"><i class="flaticon-warning"></i></div>
                        <div class="alert-text">Belum ada jawaban dari vendor.</div>
                    </div>
                @else
                    {{-- Tab Nav --}}
                    <div class="tab-nav-wrap">
                        <ul class="nav verif-tabs nav-tabs mb-0 flex-nowrap overflow-auto" role="tablist">
                            @foreach ($groupedQuestions as $sectionName => $sectionQuestions)
                                @php $tabId = 'tab-desk-' . Str::slug($sectionName ?: 'general'); @endphp
                                <li class="nav-item flex-shrink-0">
                                    <a class="nav-link {{ $loop->first ? 'active' : '' }}" data-toggle="tab"
                                        href="#{{ $tabId }}" role="tab">
                                        {{ $sectionName ?: 'General' }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    {{-- Tab Content --}}
                    <div class="tab-content pt-7">
                        @foreach ($groupedQuestions as $sectionName => $sectionQuestions)
                            @php $tabId = 'tab-desk-' . Str::slug($sectionName ?: 'general'); @endphp
                            <div class="tab-pane fade {{ $loop->first ? 'show active' : '' }}"
                                id="{{ $tabId }}" role="tabpanel">
                                <div class="table-responsive">
                                    <table class="table table-bordered table-vertical-center">
                                        <thead>
                                            <tr class="bg-light">
                                                <th style="width: 50px;" class="text-center">No</th>
                                                <th>Pertanyaan</th>
                                                <th style="width: 350px;">Jawaban Vendor</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($sectionQuestions as $q)
                                                @php
                                                    $val = $payload[$q->id] ?? null;
                                                    $isDoc =
                                                        $q->answer_type ===
                                                        \App\Models\VendorAuditQuestionTemplate::TYPE_DOCUMENT;
                                                @endphp
                                                <tr>
                                                    <td class="text-center font-weight-bold">{{ $loop->iteration }}
                                                    </td>
                                                    <td>
                                                        <div class="font-weight-bold text-dark mb-1"
                                                            style="font-size:1.05rem;">{!! nl2br(e($q->question)) !!}</div>
                                                    </td>
                                                    <td>
                                                        @if ($isDoc)
                                                            @if ($val)
                                                                @foreach ((array) $val as $docPath)
                                                                    <x-preview-doc-button :url="route('registrasi.files.show', ['application' => $audit->vendor_application_id, 'file' => \Illuminate\Support\Facades\Crypt::encryptString($docPath)])"
                                                                        label="Lihat" />
                                                                @endforeach
                                                            @else
                                                                <span class="text-muted font-italic">Tidak ada
                                                                    dokumen.</span>
                                                            @endif
                                                        @else
                                                            <div class="font-weight-bolder text-dark"
                                                                style="font-size:1.05rem;">
                                                                {{ is_array($val) ? implode(', ', $val) : $val ?? '—' }}
                                                            </div>
                                                            @php $detailVal = $payload["{$q->id}_detail"] ?? null; @endphp
                                                            @if (is_string($detailVal) && trim($detailVal) !== '')
                                                                <div class="text-muted font-size-sm mt-1">{{ $detailVal }}</div>
                                                            @endif
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
