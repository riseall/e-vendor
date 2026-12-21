<?php

namespace App\Services;

use App\Models\EvaluationSetting;
use App\Models\VendorApplication;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class QadEvaluationService
{
    /**
     * Ambil QAD supplier code milik vendor berstatus approved terbaru.
     */
    public function resolveQadSupplierCode(int $vendorId): ?string
    {
        $vendorApp = VendorApplication::where('user_id', $vendorId)
            ->where('status', VendorApplication::STATUS_APPROVED)
            ->with('general')
            ->latest('approved_at')
            ->first();

        if (!$vendorApp) {
            return null;
        }

        $code = trim((string) ($vendorApp->qad_supplier_code ?: optional($vendorApp->general)->qad_supplier_code));

        return $code !== '' ? $code : null;
    }

    /**
     * Menarik & mengkalkulasi skor QAD tahunan (Delivery, Quality, Quantity) dari SyncMaster API.
     *
     * @param int $vendorId
     * @param int $year
     * @param EvaluationSetting|null $settings
     * @return array
     */
    public function fetchQadScores($vendorId, int $year, ?EvaluationSetting $settings = null): array
    {
        if (!$settings) {
            $settings = EvaluationSetting::getSettings();
        }

        $qadCode = $this->resolveQadSupplierCode((int) $vendorId);
        if (!$qadCode) {
            throw new \RuntimeException("Vendor ID {$vendorId} belum memiliki QAD Supplier Code.");
        }

        $apiBase = rtrim((string) config('services.syncmaster.api_url'), '/');
        $apiKey  = config('services.syncmaster.key');
        if ($apiBase === '') {
            throw new \RuntimeException('Konfigurasi SYNCMASTER_API_URL belum diset.');
        }

        try {
            $response = Http::timeout(10)->withOptions([
                'verify' => config('services.syncmaster.verify', true),
            ])->withHeaders([
                'X-API-KEY' => $apiKey,
                'Accept'    => 'application/json',
            ])->get("{$apiBase}/api/vendor-evaluation/" . rawurlencode($qadCode), [
                'tahun' => $year,
            ]);
        } catch (\Throwable $e) {
            Log::error('SyncMaster vendor-evaluation unreachable: ' . $e->getMessage(), [
                'vendor_id' => $vendorId,
                'qad_code'  => $qadCode,
                'tahun'     => $year,
            ]);
            throw new \RuntimeException('Gagal terhubung ke SyncMaster API: ' . $e->getMessage(), 0, $e);
        }

        if (!$response->successful() || $response->json('status') !== 'success') {
            $msg = $response->json('message') ?: ('HTTP ' . $response->status());
            Log::warning('SyncMaster vendor-evaluation failed response', [
                'vendor_id' => $vendorId,
                'qad_code'  => $qadCode,
                'tahun'     => $year,
                'status'    => $response->status(),
                'body'      => $response->json() ?? $response->body(),
            ]);
            throw new \RuntimeException("SyncMaster API gagal untuk {$qadCode}: {$msg}");
        }

        $data  = $response->json('data') ?? [];
        $total = (int) ($data['total_po_line'] ?? 0);

        if ($total > 0) {
            $tepatWaktu  = (int) ($data['tepat_waktu'] ?? 0);
            $released    = (int) ($data['released'] ?? 0);
            $poTerpenuhi = (int) ($data['po_terpenuhi'] ?? 0);

            $deliveryScore = round(($tepatWaktu / $total) * $settings->weight_delivery, 2);
            $qualityScore  = round(($released / $total) * $settings->weight_quality, 2);
            $quantityScore = round(($poTerpenuhi / $total) * $settings->weight_quantity, 2);
        } else {
            $deliveryScore = 0.0;
            $qualityScore  = 0.0;
            $quantityScore = 0.0;
        }

        return [
            'qad_supplier_code' => $qadCode,
            'delivery_score'    => $deliveryScore,
            'quality_score'     => $qualityScore,
            'quantity_score'    => $quantityScore,
            'raw_data'          => $data,
        ];
    }
}
