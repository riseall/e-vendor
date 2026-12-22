@php
    $isRekualifikasi = $application->isRekualifikasi();
    $title = $isRekualifikasi ? __('email_requalification_received_title') : __('email_application_received_title');
    $greeting = __('email_greeting', ['name' => optional($application->user)->name ?? 'Vendor']);
    $subtitleBody = $isRekualifikasi
        ? __('email_submitted_subtitle_requalification')
        : __('email_submitted_subtitle_application');
    $subtitle = $greeting . ', ' . $subtitleBody;
@endphp
<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
</head>

<body style="margin:0; padding:0; background:#ffffff; font-family:Arial, Helvetica, sans-serif; color:#1f2933;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#ffffff;">
        <tr>
            <td align="center" style="padding:38px 16px 28px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;">
                    <tr>
                        <td align="center" style="padding-bottom:22px;">
                            <img src="https://affpublik.phapros.co.id/e-vendor/images/logo1.png" alt="Phapros"
                                width="190"
                                style="display:block; border:0; outline:none; text-decoration:none; max-width:190px;">
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="font-size:26px; font-weight:700; color:#1f2933; padding-bottom:28px;">
                            E-VENDOR
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="font-size:20px; font-weight:700; color:#1f2933; padding-bottom:14px;">
                            {{ $title }}
                        </td>
                    </tr>
                    <tr>
                        <td align="center"
                            style="font-size:15px; line-height:22px; color:#5f4b4b; padding:0 12px 20px;">
                            {{ $subtitle }}
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding-bottom:20px;">
                            <table role="presentation" cellpadding="0" cellspacing="0"
                                style="margin:0 auto; font-size:14px; color:#384150; text-align:left;">
                                <tr>
                                    <td style="padding:4px 10px; color:#6b7280;">{{ __('number') }}</td>
                                    <td style="padding:4px 10px; font-weight:700;">{{ $applicationNumber }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:4px 10px; color:#6b7280;">{{ __('company') }}</td>
                                    <td style="padding:4px 10px; font-weight:700;">
                                        {{ optional($application->general)->nama_perusahaan ?? '-' }}
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:4px 10px; color:#6b7280;">{{ __('status') }}</td>
                                    <td style="padding:4px 10px; font-weight:700;">Submitted</td>
                                </tr>
                                <tr>
                                    <td style="padding:4px 10px; color:#6b7280;">{{ __('date') }}</td>
                                    <td style="padding:4px 10px; font-weight:700;">
                                        {{ optional($application->submitted_at)->format('d/m/Y H:i') ?? '-' }}
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:4px 10px; color:#6b7280;">{{ __('estimation') }}</td>
                                    <td style="padding:4px 10px; font-weight:700;">
                                        {{ __('email_max_10_calendar_days') }}</td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:4px 0 34px;">
                            <a href="{{ route('registrasi.tracking', $applicationNumber) }}"
                                style="display:inline-block; background:#5d9cec; color:#ffffff; text-decoration:none; font-size:13px; line-height:18px; padding:6px 14px; border-radius:3px;">
                                {{ __('tracking') }}
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="font-size:12px; color:#4b5563;">
                            {{ __('email_footer_rights', ['year' => date('Y')]) }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>

</html>
