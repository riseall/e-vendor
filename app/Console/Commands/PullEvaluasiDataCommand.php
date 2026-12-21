<?php

namespace App\Console\Commands;

use App\Models\EvaluationSetting;
use App\Models\VendorAnnualEvaluation;
use App\Models\VendorApplication;
use App\Services\QadEvaluationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class PullEvaluasiDataCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'evaluasi:pull-qad-data {--year= : Tahun data evaluasi}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Tarik data evaluasi tahunan QAD (Delivery, Quality, Quantity) dari SyncMaster API per vendor';

    /**
     * Execute the console command.
     *
     * @param QadEvaluationService $qadService
     * @return int
     */
    public function handle(QadEvaluationService $qadService)
    {
        $yearOption = $this->option('year');
        if ($yearOption) {
            $year = (int) $yearOption;
        } else {
            // Pada bulan Januari, default menarik evaluasi tahun sebelumnya (Y - 1).
            $year = ((int) date('n') === 1) ? ((int) date('Y') - 1) : (int) date('Y');
        }

        $this->info("Memulai penarikan data evaluasi tahunan QAD untuk Tahun {$year}...");
        Log::info("Command evaluasi:pull-qad-data dijalankan untuk tahun {$year}");

        // Ambil semua vendor approved yang unik
        $approvedVendors = VendorApplication::where('status', VendorApplication::STATUS_APPROVED)
            ->latest('approved_at')
            ->get()
            ->unique('user_id');

        if ($approvedVendors->isEmpty()) {
            $this->warn('Tidak ada vendor berstatus Approved yang ditemukan.');
            return 0;
        }

        $settings = EvaluationSetting::getSettings();
        $processedCount = 0;
        $skippedCount = 0;

        foreach ($approvedVendors as $app) {
            $vendorId = (int) $app->user_id;

            // Skip vendor yang belum memiliki QAD Supplier Code agar tidak menimpa nilai manual QA
            if (!$qadService->resolveQadSupplierCode($vendorId)) {
                $skippedCount++;
                continue;
            }

            try {
                $scores = $qadService->fetchQadScores($vendorId, $year, $settings);

                $annual = VendorAnnualEvaluation::firstOrNew([
                    'vendor_id' => $vendorId,
                    'year'      => $year,
                ]);

                // Update skor otomatis dari API QAD
                $annual->delivery_score_avg = $scores['delivery_score'];
                $annual->quality_score_avg  = $scores['quality_score'];
                $annual->quantity_score_avg = $scores['quantity_score'];

                if (!$annual->exists) {
                    $annual->complain_score_avg = 0;
                    $annual->incoming_material_score_avg = 0;
                    $annual->safety_environment_score_avg = 0;
                }

                $annual->calculateFinalAndCategory($settings)->save();
                $processedCount++;
            } catch (\Throwable $e) {
                Log::error("Gagal menarik data QAD vendor ID {$vendorId}: " . $e->getMessage());
                $this->warn("Gagal memproses Vendor ID {$vendorId}: " . $e->getMessage());
            }
        }

        $this->info("Penarikan data QAD selesai. {$processedCount} vendor diperbarui, {$skippedCount} dilewati (tanpa kode QAD).");
        Log::info("Command evaluasi:pull-qad-data selesai untuk tahun {$year}: {$processedCount} diproses, {$skippedCount} dilewati.");

        return 0;
    }
}

