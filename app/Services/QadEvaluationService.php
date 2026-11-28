<?php

namespace App\Services;

use App\Models\EvaluationSetting;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class QadEvaluationService
{
    /**
     * Menarik & mengkalkulasi skor akhir QAD untuk 3 Aspek (Delivery, Quality, Quantity).
     * Bobot aspek merupakan nilai maksimal masing-masing parameter:
     * - Delivery (default 20): (Kedatangan tepat waktu / Total kedatangan) * weight_delivery
     * - Quality  (default 20): (Barang released / Total kedatangan) * weight_quality
     * - Quantity (default 20): (Barang tepat jumlah / Total kedatangan) * weight_quantity
     *
     * @param int $vendorId
     * @param int $month
     * @param int $year
     * @param EvaluationSetting|null $settings
     * @return array
     */
    public function fetchQadScores($vendorId, $month, $year, ?EvaluationSetting $settings = null)
    {
        if (!$settings) {
            $settings = EvaluationSetting::getSettings();
        }

        // 1. Ambil data vendor & application
        $vendor = User::find($vendorId);
        $vendorApp = \App\Models\VendorApplication::where('user_id', $vendorId)
            ->where('status', \App\Models\VendorApplication::STATUS_APPROVED)
            ->latest('approved_at')
            ->first();
        $qadCode = $vendorApp ? ($vendorApp->qad_supplier_code ?: optional($vendorApp->general)->qad_supplier_code) : null;

        // 2. Cek jika ada koneksi langsung ke DB QAD / API QAD (Placeholder untuk live integration)
        if (config('services.qad.enabled', false)) {
            return $this->fetchFromLiveQad($vendor, $qadCode, $month, $year, $settings);
        }

        // 3. Fallback / Mock Data Generator yang realistis berdasarkan ID vendor & periode
        return $this->generateMockQadScores($vendorId, $month, $year, $settings);
    }

    /**
     * Generate skor simulasi QAD yang deterministik dan konsisten per vendor & periode.
     */
    protected function generateMockQadScores($vendorId, $month, $year, EvaluationSetting $settings)
    {
        $seed = ($vendorId * 10000) + ($year * 100) + $month;
        mt_srand($seed);

        $totalArrivals = mt_rand(5, 25);

        $onTime = mt_rand(ceil($totalArrivals * 0.8), $totalArrivals);
        $released = mt_rand(ceil($totalArrivals * 0.85), $totalArrivals);
        $correctQuantity = mt_rand(ceil($totalArrivals * 0.9), $totalArrivals);

        $deliveryScore = round(($onTime / $totalArrivals) * $settings->weight_delivery, 2);
        $qualityScore  = round(($released / $totalArrivals) * $settings->weight_quality, 2);
        $quantityScore = round(($correctQuantity / $totalArrivals) * $settings->weight_quantity, 2);

        mt_srand(); // Reset PRNG seed

        return [
            'delivery_score' => $deliveryScore,
            'quality_score'  => $qualityScore,
            'quantity_score' => $quantityScore,
            'raw_data' => [
                'total_arrivals'   => $totalArrivals,
                'on_time_arrivals' => $onTime,
                'released_items'   => $released,
                'correct_quantity' => $correctQuantity,
            ]
        ];
    }

    /**
     * Method stub untuk koneksi QAD sesungguhnya di kemudian hari.
     */
    protected function fetchFromLiveQad($vendor, $qadCode, $month, $year, EvaluationSetting $settings)
    {
        // Ponytail note: Upgrade path when QAD API/DB view is available
        // Example: DB::connection('qad')->table('po_receipts')->where('supplier_code', $qadCode)...
        Log::info("Fetching live QAD data for Vendor: " . ($vendor ? $vendor->name : '-') . " (QAD Code: {$qadCode}), Periode: {$month}-{$year}");

        return [
            'qad_supplier_code' => $qadCode,
            'delivery_score' => round($settings->weight_delivery, 2),
            'quality_score'  => round($settings->weight_quality, 2),
            'quantity_score' => round($settings->weight_quantity, 2),
        ];
    }
}
