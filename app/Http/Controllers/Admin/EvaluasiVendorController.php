<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EvaluationSetting;
use App\Models\User;
use App\Models\VendorAnnualEvaluation;
use App\Models\VendorApplication;
use App\Services\QadEvaluationService;
use Illuminate\Http\Request;

class EvaluasiVendorController extends Controller
{
    protected $qadService;

    public function __construct(QadEvaluationService $qadService)
    {
        $this->qadService = $qadService;
    }

    /**
     * Halaman Utama Evaluasi Kinerja Tahunan Vendor
     */
    public function index(Request $request)
    {
        $year = (int) $request->get('year', date('Y'));

        // Ambil daftar vendor yang sudah approved beserta QAD supplier code
        $approvedApplications = VendorApplication::where('status', VendorApplication::STATUS_APPROVED)
            ->with('general')
            ->latest('approved_at')
            ->get()
            ->keyBy('user_id');

        $vendors = User::whereIn('id', $approvedApplications->keys())
            ->orderBy('name')
            ->get()
            ->map(function ($user) use ($approvedApplications) {
                $app = $approvedApplications->get($user->id);
                $user->qad_supplier_code = $app ? ($app->qad_supplier_code ?: optional($app->general)->qad_supplier_code) : null;
                $user->company_name = ($app && optional($app->general)->nama_perusahaan)
                    ? $app->general->nama_perusahaan
                    : $user->name;
                return $user;
            })
            ->sortBy('company_name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $annualEvaluations = VendorAnnualEvaluation::with(['vendor', 'approver', 'managerApprover', 'gmApprover'])
            ->where('year', $year)
            ->get()
            ->keyBy('vendor_id');

        $settings = EvaluationSetting::getSettings();

        return view('admin.evaluasi.index', compact(
            'year',
            'vendors',
            'annualEvaluations',
            'settings'
        ));
    }

    /**
     * Sync data QAD tahunan (Delivery, Quality, Quantity) via AJAX & langsung simpan ke evaluasi tahunan.
     */
    public function fetchQadData(Request $request)
    {
        $validated = $request->validate([
            'vendor_id' => 'required|exists:users,id',
            'year'      => 'required|integer|min:2020|max:2100',
        ]);

        $vendorId = (int) $validated['vendor_id'];
        $year     = (int) $validated['year'];
        $settings = EvaluationSetting::getSettings();

        try {
            $scores = $this->qadService->fetchQadScores($vendorId, $year, $settings);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $annual = VendorAnnualEvaluation::firstOrNew([
            'vendor_id' => $vendorId,
            'year'      => $year,
        ]);

        $annual->delivery_score_avg = $scores['delivery_score'];
        $annual->quality_score_avg  = $scores['quality_score'];
        $annual->quantity_score_avg = $scores['quantity_score'];

        if (!$annual->exists) {
            $annual->complain_score_avg = 0;
            $annual->incoming_material_score_avg = 0;
            $annual->safety_environment_score_avg = 0;
        }

        $annual->calculateFinalAndCategory($settings)->save();

        return response()->json([
            'success' => true,
            'message' => 'Data QAD vendor berhasil disinkronkan.',
            'scores'  => $scores,
            'annual'  => [
                'id'                         => $annual->id,
                'delivery_score_avg'         => $annual->delivery_score_avg,
                'quality_score_avg'          => $annual->quality_score_avg,
                'quantity_score_avg'         => $annual->quantity_score_avg,
                'complain_score_avg'         => $annual->complain_score_avg,
                'incoming_material_score_avg'=> $annual->incoming_material_score_avg,
                'safety_environment_score_avg'=> $annual->safety_environment_score_avg,
                'final_score'                => $annual->final_score,
                'category'                   => $annual->category,
                'status'                     => $annual->status,
                'has_score_drop_alert'       => (bool) $annual->has_score_drop_alert,
                'has_consecutive_low_alert'  => (bool) $annual->has_consecutive_low_alert,
            ],
        ]);
    }
}
