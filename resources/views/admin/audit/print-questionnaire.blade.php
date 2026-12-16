<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Kuesioner Audit - {{ $application->application_number ?? $audit->id }}</title>
    <style>
        * {
            box-sizing: border-box;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #1e293b;
            font-size: 12px;
            margin: 0;
            padding: 24px;
            background: #ffffff;
        }

        .print-toolbar {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-bottom: 16px;
        }

        .btn-print {
            background: #2563eb;
            color: #ffffff;
            border: none;
            padding: 8px 16px;
            border-radius: 6px;
            font-weight: 700;
            cursor: pointer;
        }

        .btn-close {
            background: #e2e8f0;
            color: #1e293b;
            border: none;
            padding: 8px 14px;
            border-radius: 6px;
            font-weight: 700;
            cursor: pointer;
        }

        h1 {
            font-size: 18px;
            margin: 0 0 4px;
        }

        .subtitle {
            color: #64748b;
            margin-bottom: 16px;
        }

        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }

        .meta-table td {
            padding: 6px 10px;
            border: 1px solid #cbd5e1;
        }

        .meta-label {
            width: 22%;
            font-weight: 700;
            background: #f8fafc;
        }

        .section-title {
            font-size: 14px;
            font-weight: 700;
            background: #eef2ff;
            color: #1e3a8a;
            padding: 7px 10px;
            border-left: 4px solid #4f46e5;
            margin: 16px 0 8px;
        }

        .q-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
        }

        .q-table th,
        .q-table td {
            border: 1px solid #cbd5e1;
            padding: 7px 10px;
            vertical-align: top;
            text-align: left;
        }

        .q-table th {
            background: #f1f5f9;
        }

        .box-note {
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            padding: 10px 12px;
            border-radius: 4px;
            margin-bottom: 12px;
        }

        @media print {
            body {
                padding: 0;
            }

            .print-toolbar {
                display: none;
            }

            .section-title {
                page-break-after: avoid;
            }
        }
    </style>
</head>

<body>
    <div class="print-toolbar">
        <button type="button" class="btn-close" onclick="window.close()">Tutup</button>
        <button type="button" class="btn-print" onclick="window.print()">Cetak / Simpan PDF</button>
    </div>

    <h1>Hasil Kuesioner Audit On-Desk</h1>
    <div class="subtitle">Nomor Permohonan: <strong>{{ $application->application_number ?? '-' }}</strong> &middot;
        Audit #{{ $audit->id }}</div>

    <table class="meta-table">
        <tr>
            <td class="meta-label">Perusahaan</td>
            <td>{{ optional($application->general)->nama_perusahaan ?: optional($application->user)->name ?: '-' }}</td>
            <td class="meta-label">Status Audit</td>
            <td>{{ strtoupper(str_replace('_', ' ', $audit->status)) }}</td>
        </tr>
        <tr>
            <td class="meta-label">Form Kuesioner</td>
            <td>{{ optional($audit->questionnaireForm)->title ?: 'Kuesioner Audit Standar' }}</td>
            <td class="meta-label">QA Lead</td>
            <td>{{ $audit->qa_lead_name ?: (optional($audit->qaLead)->name ?: '-') }}</td>
        </tr>
        <tr>
            <td class="meta-label">Tanggal Submit</td>
            <td>{{ optional($audit->questionnaire_submitted_at)->format('d/m/Y H:i') ?: '-' }}</td>
            <td class="meta-label">Approval Manager</td>
            <td>
                @if ($audit->managerApprover)
                    {{ $audit->managerApprover->name }}
                    ({{ optional($audit->manager_approved_at)->format('d/m/Y H:i') }})
                @else
                    -
                @endif
            </td>
        </tr>
    </table>

    @if ($audit->summary || $audit->manager_note)
        <div class="box-note">
            @if ($audit->summary)
                <div><strong>Catatan QA:</strong> {!! nl2br(e($audit->summary)) !!}</div>
            @endif
            @if ($audit->manager_note)
                <div style="margin-top:6px;"><strong>Catatan Manager:</strong> {!! nl2br(e($audit->manager_note)) !!}</div>
            @endif
        </div>
    @endif

    @php
        $payload = $audit->questionnaire_payload ?? [];
        $groupedQuestions = collect($questions)->groupBy('section');
    @endphp

    @foreach ($groupedQuestions as $sectionName => $sectionQuestions)
        <div class="section-title">{{ $sectionName ?: 'General' }}</div>
        <table class="q-table">
            <thead>
                <tr>
                    <th style="width:45px; text-align:center;">No</th>
                    <th>Pertanyaan</th>
                    <th style="width:38%;">Jawaban Vendor</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($sectionQuestions as $q)
                    @php
                        $val = $payload[$q->id] ?? null;
                        $isDoc = $q->answer_type === \App\Models\VendorAuditQuestionTemplate::TYPE_DOCUMENT;
                    @endphp
                    <tr>
                        <td style="text-align:center;">{{ $loop->iteration }}</td>
                        <td>{!! nl2br(e($q->question)) !!}</td>
                        <td>
                            @if ($isDoc)
                                @if ($val)
                                    @foreach ((array) $val as $docPath)
                                        <div>{{ basename($docPath) }}</div>
                                    @endforeach
                                @else
                                    -
                                @endif
                            @elseif (is_array($val))
                                {{ implode(', ', $val) }}
                            @else
                                {{ ($val !== null && $val !== '') ? $val : '-' }}
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    @if (isset($revisionHistory) && $revisionHistory->isNotEmpty())
        <div class="section-title">Riwayat Revisi</div>
        <table class="q-table">
            <thead>
                <tr>
                    <th style="width:140px;">Waktu</th>
                    <th style="width:160px;">Oleh</th>
                    <th>Catatan</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($revisionHistory as $rev)
                    @php $notes = $rev->metadata['notes'] ?? []; @endphp
                    <tr>
                        <td>{{ optional($rev->created_at)->format('d/m/Y H:i') }}</td>
                        <td>{{ optional($rev->user)->name ?: 'Sistem' }}</td>
                        <td>
                            @if (!empty($notes))
                                <ul style="margin:0; padding-left:16px;">
                                    @foreach ((array) $notes as $n)
                                        <li>{{ $n }}</li>
                                    @endforeach
                                </ul>
                            @else
                                -
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <script>
        if (window.self !== window.top) {
            var toolbar = document.querySelector('.print-toolbar');
            if (toolbar) toolbar.style.display = 'none';
        }
    </script>
</body>

</html>
