<!DOCTYPE html>
<html>

<head>
    <meta charset="utf-8">
    <title>Permohonan Persetujuan Manager QA - Audit Vendor</title>
</head>

<body style="margin:0; padding:0; background:#ffffff; font-family:Arial, Helvetica, sans-serif; color:#1f2933;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td align="center" style="padding:38px 16px 28px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:540px;">
                    <tr>
                        <td align="center" style="padding-bottom:22px;">
                            <img src="https://affpublik.phapros.co.id/e-vendor/images/logo1.png" alt="Phapros"
                                width="190"
                                style="display:block; border:0; outline:none; text-decoration:none; max-width:190px;">
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="font-size:26px; font-weight:700; padding-bottom:28px;">E-VENDOR</td>
                    </tr>
                    <tr>
                        <td align="center" style="font-size:20px; color:#0284c7; padding-bottom:14px;">
                            Menunggu Persetujuan Manager QA
                        </td>
                    </tr>
                    <tr>
                        <td align="center"
                            style="font-size:15px; line-height:22px; color:#4b5563; padding-bottom:20px;">
                            Halo Manager QA,<br><br>
                            Hasil audit <strong>{{ $audit->isOnDesk() ? 'On-Desk (Kuesioner)' : 'On-Site' }}</strong>
                            untuk vendor <strong>{{ optional($application->general)->nama_perusahaan ?? '-' }}</strong>
                            (No. Permohonan: <strong>{{ $applicationNumber }}</strong>) telah selesai diverifikasi oleh tim QA
                            dan menunggu persetujuan Anda.
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:4px 0 34px;">
                            <a href="{{ url('/qa/audit/' . $audit->id) }}"
                                style="display:inline-block; background:#0284c7; color:#ffffff; text-decoration:none; font-size:13px; padding:9px 18px; border-radius:3px;">
                                TINJAU &amp; SETUJUI AUDIT
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="font-size:12px; color:#6b7280;">
                            E-Vendor &copy;{{ date('Y') }} PT. Phapros, Tbk. - All rights reserved.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>

</html>
