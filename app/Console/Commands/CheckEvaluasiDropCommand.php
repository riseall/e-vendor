<?php

namespace App\Console\Commands;

use App\Models\VendorAnnualEvaluation;
use App\Models\VendorApplication;
use App\Services\VendorRequalificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CheckEvaluasiDropCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'evaluasi:check-drop-score {--year= : Tahun evaluasi yang dicek}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cek penurunan skor evaluasi tahunan vendor (>= 20%) dan picu draf rekualifikasi otomatis';

    /**
     * Execute the console command.
     *
     * @param VendorRequalificationService $requalificationService
     * @return int
     */
    public function handle(VendorRequalificationService $requalificationService)
    {
        $yearOption = $this->option('year');
        if ($yearOption) {
            $currentYear = (int) $yearOption;
        } else {
            $currentYear = ((int) date('n') === 1) ? ((int) date('Y') - 1) : (int) date('Y');
        }

        $prevYear = $currentYear - 1;

        $this->info("Memeriksa penurunan skor evaluasi tahunan: Tahun {$currentYear} vs {$prevYear}...");
        Log::info("Command evaluasi:check-drop-score dijalankan untuk tahun {$currentYear}");

        $currentEvaluations = VendorAnnualEvaluation::where('year', $currentYear)->get();
        $triggeredCount = 0;

        foreach ($currentEvaluations as $curr) {
            $vendorId = $curr->vendor_id;

            $prev = VendorAnnualEvaluation::where('vendor_id', $vendorId)
                ->where('year', $prevYear)
                ->first();

            if (!$prev || $prev->final_score <= 0 || $curr->final_score <= 0) {
                continue;
            }

            $dropPercent = (($prev->final_score - $curr->final_score) / $prev->final_score) * 100;

            if ($dropPercent >= 20.0) {
                $approvedApp = VendorApplication::where('user_id', $vendorId)
                    ->where('status', VendorApplication::STATUS_APPROVED)
                    ->latest('approved_at')
                    ->first();

                if (!$approvedApp) {
                    continue;
                }

                if ($requalificationService->getActiveRequalification($vendorId)) {
                    continue;
                }

                $dropFormatted = number_format($dropPercent, 1);
                $note = "Penurunan performa skor tahunan sebesar {$dropFormatted}% (dari {$prev->final_score} ke {$curr->final_score})";

                $newDraft = $requalificationService->createRequalificationDraft(
                    $approvedApp,
                    VendorApplication::REASON_EVALUATION_DROP,
                    $note
                );

                $triggeredCount++;
                $this->info("Rekualifikasi dipicu untuk Vendor ID: {$vendorId} karena skor drop {$dropFormatted}% (App ID: {$newDraft->id})");
            }
        }

        $this->info("Pemeriksaan selesai. Total rekualifikasi dipicu: {$triggeredCount}");
        Log::info("Command evaluasi:check-drop-score selesai. Total dipicu: {$triggeredCount}");

        return 0;
    }
}

