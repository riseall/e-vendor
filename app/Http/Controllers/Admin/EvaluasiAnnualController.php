<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\VendorAnnualEvaluationApprovedMail;
use App\Mail\VendorAnnualEvaluationAwaitingGmApprovalMail;
use App\Mail\VendorAnnualEvaluationAwaitingVerificationMail;
use App\Mail\VendorConsecutiveLowAlertMail;
use App\Models\EvaluationSetting;
use App\Models\User;
use App\Models\VendorAnnualEvaluation;
use App\Models\VendorApplication;
use App\Services\QadEvaluationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class EvaluasiAnnualController extends Controller
{
    /**
     * Hitung / kalkulasi evaluasi tahunan untuk tahun tertentu (Reusable untuk Controller & Artisan Command)
     * Menarik skor Delivery/Quality/Quantity langsung dari SyncMaster API dan menggabungkannya dengan skor manual QA.
     *
     * @param int $year
     * @return array
     */
    public static function computeAnnualForYear(int $year): array
    {
        $settings = EvaluationSetting::getSettings();
        $qadService = app(QadEvaluationService::class);

        $approvedVendorIds = VendorApplication::where('status', VendorApplication::STATUS_APPROVED)
            ->pluck('user_id');
        $existingAnnualIds = VendorAnnualEvaluation::where('year', $year)
            ->pluck('vendor_id');

        $vendorIds = $approvedVendorIds->merge($existingAnnualIds)->unique()->values();

        if ($vendorIds->isEmpty()) {
            return [
                'success' => false,
                'count'   => 0,
                'message' => "Belum ada vendor approved untuk tahun $year.",
            ];
        }

        $qadCodesByVendor = [];
        $approvedApps = VendorApplication::whereIn('user_id', $vendorIds)
            ->where('status', VendorApplication::STATUS_APPROVED)
            ->with('general')
            ->latest('approved_at')
            ->get();
        foreach ($approvedApps as $app) {
            if (isset($qadCodesByVendor[$app->user_id])) {
                continue;
            }
            $code = trim((string) ($app->qad_supplier_code ?: $app->general?->qad_supplier_code));
            if ($code !== '') {
                $qadCodesByVendor[$app->user_id] = $code;
            }
        }

        $processedCount = 0;

        foreach ($vendorIds as $vendorId) {
            $annual = VendorAnnualEvaluation::firstOrNew([
                'vendor_id' => $vendorId,
                'year'      => $year,
            ]);

            $qadCode = $qadCodesByVendor[$vendorId] ?? null;
            $qadSynced = false;

            if ($qadCode) {
                try {
                    $scores = $qadService->fetchQadScores((int) $vendorId, $year, $settings, $qadCode);
                    $annual->delivery_score_avg = $scores['delivery_score'];
                    $annual->quality_score_avg  = $scores['quality_score'];
                    $annual->quantity_score_avg = $scores['quantity_score'];
                    $qadSynced = true;
                } catch (\Throwable $e) {
                    Log::warning("Gagal sinkron API QAD saat generate tahunan vendor ID {$vendorId}: " . $e->getMessage());
                }
            }

            // Skip membuat baris baru 0 semua untuk vendor tanpa kode QAD dan tanpa nilai manual yang pernah diimport
            if (!$annual->exists && !$qadSynced) {
                continue;
            }

            if (!$annual->exists) {
                $annual->complain_score_avg = 0;
                $annual->incoming_material_score_avg = 0;
                $annual->safety_environment_score_avg = 0;
            }

            $annual->calculateFinalAndCategory($settings)->save();
            $processedCount++;
        }

        if ($processedCount === 0) {
            return [
                'success' => false,
                'count'   => 0,
                'message' => "Tidak ada data evaluasi tahunan yang dapat digenerate untuk tahun $year (pastikan QAD Supplier Code tersedia atau nilai manual sudah diunggah).",
            ];
        }

        return [
            'success' => true,
            'count'   => $processedCount,
            'message' => "Evaluasi tahunan untuk tahun $year berhasil digenerate ({$processedCount} vendor).",
        ];
    }

    /**
     * Generate / Kalkulasi Evaluasi Tahunan per Vendor via Web Admin
     */
    public function generateAnnual(Request $request)
    {
        $year = (int) $request->input('year', date('Y'));
        $result = self::computeAnnualForYear($year);

        if (!$result['success']) {
            return redirect()->back()->with('warning', $result['message']);
        }

        // Kirim email notifikasi ke Manager Pengadaan bahwa evaluasi tahunan siap diverifikasi
        try {
            $managers = User::permission('notify-evaluasi-manager')
                ->where('is_active', true)
                ->whereNotNull('email')
                ->get();
            $managerEmails = $managers->pluck('email')->unique()->filter()->values()->all();

            if (!empty($managerEmails) && ($result['count'] ?? 0) > 0) {
                Mail::to($managerEmails)->queue(new VendorAnnualEvaluationAwaitingVerificationMail($year, (int) $result['count']));
            }
        } catch (\Exception $e) {
            Log::error("Gagal mengirim email notifikasi verifikasi evaluasi tahunan ke Manager: " . $e->getMessage());
        }

        return redirect()->route('admin.evaluasi.index', ['year' => $year])
            ->with('success', $result['message']);
    }

    /**
     * Halaman Khusus Approval Evaluasi Tahunan untuk Manager & GM
     */
    public function approvalIndex(Request $request)
    {
        $year = (int) $request->get('year', date('Y'));
        $statusFilter = (string) $request->get('status', 'all');
        if (!in_array($statusFilter, ['all', 'draft', 'verified_manager', 'approved'], true)) {
            $statusFilter = 'all';
        }

        $allYearEvaluations = VendorAnnualEvaluation::with(['vendor', 'approver', 'managerApprover', 'gmApprover'])
            ->where('year', $year)
            ->get();

        $totalEvaluations = $allYearEvaluations->count();
        $pendingManagerCount = $allYearEvaluations->filter(function ($item) {
            return $item->isDraft();
        })->count();
        $pendingGmCount = $allYearEvaluations->filter(function ($item) {
            return $item->isVerifiedManager();
        })->count();
        $approvedCount = $allYearEvaluations->filter(function ($item) {
            return $item->isApproved();
        })->count();

        $annualEvaluations = $allYearEvaluations;
        if ($statusFilter === 'draft') {
            $annualEvaluations = $allYearEvaluations->filter(function ($item) {
                return $item->isDraft();
            })->values();
        } elseif ($statusFilter === 'verified_manager') {
            $annualEvaluations = $allYearEvaluations->filter(function ($item) {
                return $item->isVerifiedManager();
            })->values();
        } elseif ($statusFilter === 'approved') {
            $annualEvaluations = $allYearEvaluations->filter(function ($item) {
                return $item->isApproved();
            })->values();
        }

        $vendorMeta = $this->resolveVendorMeta($annualEvaluations->pluck('vendor_id')->unique()->filter()->values());
        $vendorCodes = $vendorMeta['codes'];
        $vendorNames = $vendorMeta['names'];
        $settings = EvaluationSetting::getSettings();

        return view('admin.evaluasi.approval', compact(
            'year',
            'statusFilter',
            'annualEvaluations',
            'vendorCodes',
            'vendorNames',
            'settings',
            'totalEvaluations',
            'pendingManagerCount',
            'pendingGmCount',
            'approvedCount'
        ));
    }

    /**
     * Resolve map vendor_id => qad_supplier_code & nama_perusahaan dari VendorApplication.
     */
    protected function resolveVendorMeta($vendorIds): array
    {
        if (empty($vendorIds) || (is_object($vendorIds) && $vendorIds->isEmpty())) {
            return ['codes' => [], 'names' => []];
        }

        $apps = VendorApplication::whereIn('user_id', $vendorIds)
            ->where('status', VendorApplication::STATUS_APPROVED)
            ->with('general')
            ->latest('approved_at')
            ->get();

        $codes = [];
        $names = [];
        foreach ($apps as $app) {
            if (!isset($codes[$app->user_id])) {
                $codes[$app->user_id] = $app->qad_supplier_code ?: $app->general?->qad_supplier_code;
            }
            if (!isset($names[$app->user_id]) && $app->general?->nama_perusahaan) {
                $names[$app->user_id] = $app->general->nama_perusahaan;
            }
        }

        return ['codes' => $codes, 'names' => $names];
    }

    /**
     * Tahap 1 Approval: Verifikasi Evaluasi Tahunan oleh Manager Pengadaan
     */
    public function verifyManager(Request $request, $id)
    {
        $annual = VendorAnnualEvaluation::with('vendor')->findOrFail($id);
        $vendorName = $annual->vendor?->name ?: 'Vendor';

        if (!$this->performVerifyManager($annual, $request->input('notes'))) {
            return redirect()->back()->with('warning', "Evaluasi Tahunan Vendor {$vendorName} sudah diverifikasi atau disahkan sebelumnya.");
        }

        return redirect()->back()->with('success', "Evaluasi Tahunan Vendor {$vendorName} berhasil diverifikasi oleh Manager Pengadaan. Menunggu pengesahan GM.");
    }

    /**
     * Bulk Tahap 1 Approval: Verifikasi beberapa Evaluasi Tahunan sekaligus oleh Manager Pengadaan
     */
    public function bulkVerifyManager(Request $request)
    {
        $data = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $evaluations = VendorAnnualEvaluation::with('vendor')->whereIn('id', $data['ids'])->get();
        $processed = 0;
        $skipped = 0;

        foreach ($evaluations as $annual) {
            if ($this->performVerifyManager($annual)) {
                $processed++;
            } else {
                $skipped++;
            }
        }

        if ($processed === 0) {
            return redirect()->back()->with('warning', 'Tidak ada evaluasi berstatus Menunggu Manager yang dapat diverifikasi.');
        }

        $msg = "{$processed} evaluasi tahunan berhasil diverifikasi oleh Manager Pengadaan.";
        if ($skipped > 0) {
            $msg .= " ({$skipped} dilewati karena status sudah berubah.)";
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Tahap 2 Approval: Pengesahan Akhir Evaluasi Tahunan oleh GM Pengadaan
     * Setelah disahkan GM, status menjadi approved dan laporan otomatis terkirim ke vendor.
     */
    public function approveGm(Request $request, $id)
    {
        $annual = VendorAnnualEvaluation::with('vendor')->findOrFail($id);
        $vendorName = $annual->vendor?->name ?: 'Vendor';

        if ($annual->isApproved()) {
            return redirect()->back()->with('warning', "Evaluasi Tahunan Vendor {$vendorName} sudah disahkan sebelumnya.");
        }

        if (!$this->performApproveGm($annual, $request->input('notes'))) {
            return redirect()->back()->with('error', "Evaluasi Tahunan Vendor {$vendorName} belum diverifikasi oleh Manager Pengadaan.");
        }

        return redirect()->back()->with('success', "Evaluasi Tahunan Vendor {$vendorName} resmi disahkan oleh GM Pengadaan. Laporan evaluasi otomatis terkirim ke vendor.");
    }

    /**
     * Bulk Tahap 2 Approval: Pengesahan Akhir beberapa Evaluasi Tahunan sekaligus oleh GM Pengadaan
     */
    public function bulkApproveGm(Request $request)
    {
        $data = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $evaluations = VendorAnnualEvaluation::with('vendor')->whereIn('id', $data['ids'])->get();
        $processed = 0;
        $skipped = 0;

        foreach ($evaluations as $annual) {
            if ($this->performApproveGm($annual)) {
                $processed++;
            } else {
                $skipped++;
            }
        }

        if ($processed === 0) {
            return redirect()->back()->with('warning', 'Tidak ada evaluasi berstatus Menunggu GM yang dapat disahkan.');
        }

        $msg = "{$processed} evaluasi tahunan resmi disahkan oleh GM Pengadaan dan laporan terkirim ke vendor.";
        if ($skipped > 0) {
            $msg .= " ({$skipped} dilewati karena belum diverifikasi Manager atau sudah disahkan.)";
        }

        return redirect()->back()->with('success', $msg);
    }

    private function performVerifyManager(VendorAnnualEvaluation $annual, ?string $notes = null): bool
    {
        if (!$annual->isDraft()) {
            return false;
        }

        $annual->status = VendorAnnualEvaluation::STATUS_VERIFIED_MANAGER;
        $annual->manager_approved_by = Auth::id();
        $annual->manager_approved_at = now();
        $annual->manager_notes = $notes !== null ? $notes : $annual->manager_notes;
        $annual->save();

        // Kirim email notifikasi ke GM Pengadaan bahwa evaluasi tahunan siap disahkan
        try {
            $gms = User::permission('notify-evaluasi-gm')
                ->where('is_active', true)
                ->whereNotNull('email')
                ->get();
            $gmEmails = $gms->pluck('email')->unique()->filter()->values()->all();

            if (!empty($gmEmails)) {
                Mail::to($gmEmails)->queue(new VendorAnnualEvaluationAwaitingGmApprovalMail($annual));
            }
        } catch (\Exception $e) {
            Log::error("Gagal mengirim email notifikasi pengesahan evaluasi tahunan ke GM: " . $e->getMessage());
        }

        return true;
    }

    private function performApproveGm(VendorAnnualEvaluation $annual, ?string $notes = null): bool
    {
        if (!$annual->isVerifiedManager()) {
            return false;
        }

        $annual->status = VendorAnnualEvaluation::STATUS_APPROVED;
        $annual->gm_approved_by = Auth::id();
        $annual->gm_approved_at = now();
        $annual->gm_notes = $notes !== null ? $notes : $annual->gm_notes;

        // Pertahankan backward compatibility
        $annual->approved_by = Auth::id();
        $annual->approved_at = now();
        $annual->notes = $notes !== null ? $notes : $annual->notes;
        $annual->save();

        // 1. Kirim laporan evaluasi otomatis ke vendor via Email
        try {
            if ($annual->vendor && !empty($annual->vendor->email)) {
                $vendorLocale = $annual->vendor?->locale ?: 'en';
                Mail::to($annual->vendor->email)->queue(
                    (new VendorAnnualEvaluationApprovedMail($annual))->locale($vendorLocale)
                );
            }
        } catch (\Exception $e) {
            Log::error("Gagal mengirim email laporan evaluasi tahunan ke vendor ID {$annual->vendor_id}: " . $e->getMessage());
        }

        // 2. Jika kategori KURANG 2 tahun berturut-turut, kirim notifikasi khusus ke Pengadaan & QA
        if ($annual->has_consecutive_low_alert) {
            try {
                $officers = User::permission('notify-evaluasi-alert')
                    ->where('is_active', true)
                    ->whereNotNull('email')
                    ->get();
                $emails = $officers->pluck('email')->unique()->filter()->values()->all();

                if (!empty($emails)) {
                    Mail::to($emails)->queue(new VendorConsecutiveLowAlertMail($annual));
                }
            } catch (\Exception $e) {
                Log::error("Gagal mengirim email peringatan 2 tahun berturut-turut ke Pengadaan & QA: " . $e->getMessage());
            }
        }

        return true;
    }

    /**
     * Alias backward compatibility untuk approval
     */
    public function approveAnnual(Request $request, $id)
    {
        return $this->approveGm($request, $id);
    }

    /**
     * Aksi Manual Peringatan Alert (Trigger Rekualifikasi / Ubah Status Vendor)
     */
    public function triggerAction(Request $request, $id)
    {
        $user = Auth::user();
        abort_unless($user && ($user->can('evaluasi-create') || $user->can('evaluasi-verify-manager') || $user->can('rekualifikasi-initiate')), 403);

        $annual = VendorAnnualEvaluation::findOrFail($id);
        $action = $request->input('action_type'); // rekualifikasi, terminated, suspended, qualified_with_notes

        if ($action === 'rekualifikasi') {
            $latestApp = VendorApplication::where('user_id', $annual->vendor_id)
                ->where('status', VendorApplication::STATUS_APPROVED)
                ->latest('approved_at')
                ->first();

            if (!$latestApp) {
                $latestApp = VendorApplication::where('user_id', $annual->vendor_id)
                    ->orderBy('id', 'desc')
                    ->first();
            }

            if ($latestApp) {
                app(\App\Services\VendorRequalificationService::class)->createRequalificationDraft(
                    $latestApp,
                    VendorApplication::REASON_EVALUATION_DROP,
                    "Triggered dari Evaluasi Tahunan {$annual->year} (Skor: {$annual->final_score})",
                    Auth::id()
                );
            }

            $annual->decision_status = 'rekualifikasi_triggered';
            $annual->save();

            return redirect()->back()->with('success', "Proses Rekualifikasi Vendor berhasil ditrigger.");
        } elseif (in_array($action, ['terminated', 'suspended', 'qualified_with_notes'])) {
            $annual->decision_status = $action;
            $annual->save();

            return redirect()->back()->with('success', "Status tindakan vendor berhasil diperbarui ke: " . strtoupper(str_replace('_', ' ', $action)));
        }

        return redirect()->back()->with('error', "Aksi tidak valid.");
    }
}
