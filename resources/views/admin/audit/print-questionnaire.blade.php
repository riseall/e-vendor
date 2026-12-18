<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">

<head>
    <meta charset="utf-8">
    <title>{{ optional($audit->questionnaireForm)->document_number ?: 'Kuesioner Audit' }} -
        {{ $application->application_number ?? $audit->id }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm 15mm 18mm 15mm;

            @bottom-right {
                content: "{{ __('page') }} " counter(page) " {{ __('of') }} " counter(pages);
                font-family: Arial, Helvetica, sans-serif;
                font-size: 10px;
                color: #111827;
            }
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #111827;
            font-size: 11px;
            line-height: 1.35;
            margin: 0;
            padding: 16px 24px;
            background: #ffffff;
        }

        .print-toolbar {
            display: flex;
            justify-content: flex-end;
            gap: 8px;
            margin-bottom: 14px;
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

        .doc-wrapper {
            width: 100%;
            border-collapse: collapse;
        }

        .doc-wrapper>thead {
            display: table-header-group;
        }

        .doc-header-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-bottom: 6px;
        }

        .doc-number {
            font-size: 10.5px;
            font-weight: 700;
            color: #111827;
            padding-bottom: 4px;
        }

        .doc-logo {
            height: 38px;
            width: auto;
            object-fit: contain;
        }

        .doc-title-box {
            border: 1px solid #111827;
            text-align: center;
            font-size: 13px;
            font-weight: 700;
            padding: 5px 10px;
            margin-bottom: 14px;
            letter-spacing: 0.2px;
        }

        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
        }

        .info-table td {
            border: 1px solid #111827;
            padding: 6px 8px;
            vertical-align: top;
            font-size: 11px;
        }

        .info-label {
            width: 38%;
        }

        .info-colon {
            width: 18px;
            text-align: center;
        }

        .info-val {
            min-height: 28px;
        }

        .page-break {
            page-break-after: always;
            break-after: page;
        }

        .q-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
        }

        .q-table thead {
            display: table-header-group;
        }

        .q-table th,
        .q-table td {
            border: 1px solid #111827;
            padding: 5px 7px;
            vertical-align: middle;
            text-align: left;
            font-size: 10.5px;
        }

        .q-table th {
            font-weight: 700;
            background: #ffffff;
        }

        .q-table tr {
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .col-sec {
            width: 28px;
            text-align: center !important;
        }

        .col-no {
            width: 38px;
            text-align: center !important;
            font-weight: 700;
        }

        .col-q {
            width: auto;
        }

        .col-yn {
            width: 38px;
            text-align: center !important;
            font-weight: 700;
            font-size: 12px !important;
        }

        .col-ket {
            width: 110px;
            vertical-align: top !important;
            word-break: break-word;
        }

        .col-ans {
            vertical-align: top !important;
            word-break: break-word;
        }

        .sign-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .sign-table th,
        .sign-table td {
            border: 1px solid #111827;
            padding: 6px 8px;
            font-size: 10.5px;
            vertical-align: top;
            text-align: left;
        }

        .sign-table thead th {
            background: #f1efe6;
            font-weight: 700;
        }

        .sign-label {
            width: 16%;
        }

        .sign-val {
            width: 49%;
        }

        .sign-stamp {
            width: 35%;
            vertical-align: middle !important;
            text-align: center !important;
            color: #4b5563;
            font-size: 10px;
        }

        .sign-decl {
            font-size: 10px !important;
            line-height: 1.4;
        }

        .internal-notes {
            margin-top: 18px;
            border: 1px solid #9ca3af;
            padding: 8px 10px;
            font-size: 10px;
            background: #f9fafb;
            break-inside: avoid;
        }

        @media print {
            body {
                padding: 0;
            }

            .print-toolbar {
                display: none;
            }
        }
    </style>
</head>

<body>
    @php
        $general = optional($application->general);
        $form = optional($audit->questionnaireForm);
        $docNumber = $form->document_number ?: ($form->code ?: '-');
        $formTitle = strtoupper($form->name ?: 'VENDOR QUESTIONNAIRE');
        $companyName = $general->nama_perusahaan ?: (optional($application->user)->name ?: '-');
        $payload = $audit->questionnaire_payload ?? [];
        $groupedQuestions = collect($questions)->groupBy('section');
    @endphp

    <div class="print-toolbar">
        <select aria-label="Language"
            style="padding:6px 10px; border:1px solid #cbd5e1; border-radius:6px; font-weight:700; font-size:11px; background:#fff;"
            onchange="window.location.search='?lang='+this.value">
            <option value="id" {{ app()->getLocale() === 'id' ? 'selected' : '' }}>Bahasa Indonesia</option>
            <option value="en" {{ app()->getLocale() === 'en' ? 'selected' : '' }}>English</option>
            <option value="zh" {{ app()->getLocale() === 'zh' ? 'selected' : '' }}>中文</option>
        </select>
        <button type="button" class="btn-close" onclick="window.close()">{{ __('close') }}</button>
        <button type="button" class="btn-print" onclick="window.print()">{{ __('print_save_pdf') }}</button>
    </div>

    <table class="doc-wrapper">
        <thead>
            <tr>
                <td>
                    <div class="doc-header-top">
                        <div class="doc-number">{{ __('no_document') }} : {{ $docNumber }}</div>
                        <img src="{{ asset('images/logo1.png') }}" alt="Phapros" class="doc-logo">
                    </div>
                    <div class="doc-title-box">{{ $formTitle }}</div>
                </td>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    {{-- Page 1: Vendor Company Information --}}
                    <table class="info-table">
                        <tr>
                            <td class="info-label">{{ __('name_of_vendor_company') }}</td>
                            <td class="info-colon">:</td>
                            <td class="info-val">{{ $companyName }}</td>
                        </tr>
                        <tr>
                            <td class="info-label">{{ __('corporate_hq_address') }}</td>
                            <td class="info-colon">:</td>
                            <td class="info-val">{{ $general->alamat_perusahaan ?: '-' }}</td>
                        </tr>
                        <tr>
                            <td class="info-label">{{ __('telephone_number') }}</td>
                            <td class="info-colon">:</td>
                            <td class="info-val">{{ $general->telepon_perusahaan ?: '-' }}</td>
                        </tr>
                        <tr>
                            <td class="info-label">{{ __('manufacturing_site_address') }}
                            </td>
                            <td class="info-colon">:</td>
                            <td class="info-val">-</td>
                        </tr>
                        <tr>
                            <td class="info-label">{{ __('telephone_number') }}</td>
                            <td class="info-colon">:</td>
                            <td class="info-val">-</td>
                        </tr>
                        <tr>
                            <td class="info-label">{{ __('website_address') }}</td>
                            <td class="info-colon">:</td>
                            <td class="info-val">{{ $general->website ?: '-' }}</td>
                        </tr>
                    </table>

                    <div class="page-break"></div>

                    {{-- Section Questions --}}
                    @foreach ($groupedQuestions as $sectionName => $sectionQuestions)
                        @php $sectionNum = $loop->iteration; @endphp
                        <table class="q-table">
                            <thead>
                                <tr>
                                    <th class="col-sec">{{ $sectionNum }}</th>
                                    <th colspan="2">{{ $sectionName ?: 'General' }}</th>
                                    <th class="col-yn">{{ __('yes') }}</th>
                                    <th class="col-yn">{{ __('no') }}</th>
                                    <th class="col-yn">N/A</th>
                                    <th class="col-ket" style="text-align:center;">{{ __('remarks') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($sectionQuestions as $q)
                                    @php
                                        $val = $payload[$q->id] ?? null;
                                        $detailVal = $payload["{$q->id}_detail"] ?? null;
                                        $isYesNo =
                                            $q->answer_type === \App\Models\VendorAuditQuestionTemplate::TYPE_YES_NO;
                                        $isDoc =
                                            $q->answer_type === \App\Models\VendorAuditQuestionTemplate::TYPE_DOCUMENT;
                                        $ansNorm = is_string($val) ? strtolower(trim($val)) : '';
                                    @endphp
                                    <tr>
                                        @if ($loop->first)
                                            <td class="col-sec" rowspan="{{ $sectionQuestions->count() }}"></td>
                                        @endif
                                        <td class="col-no">{{ $sectionNum }}.{{ $loop->iteration }}</td>
                                        <td class="col-q">{!! nl2br(e($q->question)) !!}</td>

                                        @if ($isYesNo)
                                            <td class="col-yn">{{ $ansNorm === 'yes' ? '✓' : '' }}</td>
                                            <td class="col-yn">{{ $ansNorm === 'no' ? '✓' : '' }}</td>
                                            <td class="col-yn">{{ in_array($ansNorm, ['na', 'n/a'], true) ? '✓' : '' }}
                                            </td>
                                        @else
                                            <td colspan="3" class="col-ans">
                                                @if ($isDoc)
                                                    @if ($val)
                                                        @foreach ((array) $val as $docPath)
                                                            <div>{{ basename($docPath) }}</div>
                                                        @endforeach
                                                    @else
                                                        -
                                                    @endif
                                                @elseif (is_array($val))
                                                    {{ !empty($val) ? implode(', ', $val) : '-' }}
                                                @else
                                                    {!! $val !== null && $val !== '' ? nl2br(e($val)) : '-' !!}
                                                @endif
                                            </td>
                                        @endif
                                        <td class="col-ket">{!! ($isYesNo && is_string($detailVal) && trim($detailVal) !== '') ? nl2br(e($detailVal)) : '&nbsp;' !!}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endforeach

                    {{-- Filled By Sign-off Box --}}
                    <table class="sign-table">
                        <thead>
                            <tr>
                                <th colspan="2">{{ __('filled_by') }}</th>
                                <th>{{ __('signature_stamp') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="sign-label">{{ __('name') }}</td>
                                <td class="sign-val">
                                    {{ $general->pic_nama ?: (optional($application->user)->name ?: '-') }}</td>
                                <td rowspan="4" class="sign-stamp">
                                    {{-- @if ($audit->questionnaire_submitted_at)
                                        Submitted electronically<br>
                                        {{ $audit->questionnaire_submitted_at->format('d/m/Y H:i') }}
                                    @else
                                        &nbsp;
                                    @endif --}}
                                </td>
                            </tr>
                            <tr>
                                <td class="sign-label">{{ __('position') }}</td>
                                <td class="sign-val">-</td>
                            </tr>
                            <tr>
                                <td class="sign-label">{{ __('date') }}</td>
                                <td class="sign-val">
                                    {{ optional($audit->questionnaire_submitted_at)->format('d/m/Y') ?: '-' }}</td>
                            </tr>
                            <tr>
                                <td colspan="2" class="sign-decl">
                                    {{ __('questionnaire_declaration') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>

                    @if ($audit->summary || $audit->manager_note || (isset($revisionHistory) && $revisionHistory->isNotEmpty()))
                        <div class="internal-notes">
                            @if ($audit->summary)
                                <div><strong>{{ __('qa_notes') }}:</strong> {!! nl2br(e($audit->summary)) !!}</div>
                            @endif
                            @if ($audit->manager_note)
                                <div style="margin-top:4px;"><strong>{{ __('manager_notes') }}:</strong> {!! nl2br(e($audit->manager_note)) !!}
                                </div>
                            @endif
                            @if (isset($revisionHistory) && $revisionHistory->isNotEmpty())
                                <div style="margin-top:6px;">
                                    <strong>{{ __('revision_history') }}:</strong>
                                    <ul style="margin:2px 0 0; padding-left:16px;">
                                        @foreach ($revisionHistory as $rev)
                                            @foreach ((array) ($rev->metadata['notes'] ?? []) as $n)
                                                <li>{{ optional($rev->created_at)->format('d/m/Y H:i') }}
                                                    ({{ optional($rev->user)->name ?: __('system') }})
                                                    :
                                                    {{ $n }}</li>
                                            @endforeach
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                    @endif
                </td>
            </tr>
        </tbody>
    </table>

    <script>
        if (window.self !== window.top) {
            document.querySelectorAll('.print-toolbar .btn-close, .print-toolbar .btn-print').forEach(function(el) {
                el.style.display = 'none';
            });
        }
    </script>
</body>

</html>
