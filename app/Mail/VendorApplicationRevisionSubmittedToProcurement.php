<?php

namespace App\Mail;

use App\Models\VendorApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Carbon\Carbon;

class VendorApplicationRevisionSubmittedToProcurement extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public VendorApplication $application;
    public string $applicationNumber;
    public ?Carbon $deadline;

    public function __construct(
        VendorApplication $application,
        string $applicationNumber,
        ?Carbon $deadline = null
    )
    {
        $this->application = $application;
        $this->applicationNumber = $applicationNumber;
        $this->deadline = $deadline;
    }

    public function build()
    {
        return $this->subject('Revisi Vendor Telah Dikirim: ' . $this->applicationNumber)
            ->view('emails.vendor-application-revision-submitted-procurement');
    }
}
