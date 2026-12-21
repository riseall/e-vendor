<?php

namespace App\Mail;

use App\Models\VendorApplication;
use App\Models\VendorAudit;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class VendorAuditAwaitingManagerApprovalMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public VendorApplication $application;
    public VendorAudit $audit;
    public string $applicationNumber;

    public function __construct(
        VendorApplication $application,
        VendorAudit $audit,
        string $applicationNumber
    ) {
        $this->application = $application;
        $this->audit = $audit;
        $this->applicationNumber = $applicationNumber;
    }

    public function build()
    {
        $vendorName = optional($this->application->general)->nama_perusahaan ?? '-';
        $typeLabel = $this->audit->isOnDesk() ? 'On-Desk' : 'On-Site';

        return $this->subject("[E-VENDOR] Permohonan Persetujuan Manager QA - Audit {$typeLabel} ({$vendorName})")
            ->view('emails.vendor-audit-awaiting-manager-approval');
    }
}
