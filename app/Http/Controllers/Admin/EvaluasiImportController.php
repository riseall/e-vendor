<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EvaluationSetting;
use App\Models\VendorAnnualEvaluation;
use App\Models\VendorApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\SimpleExcel\SimpleExcelReader;

class EvaluasiImportController extends Controller
{
    /**
     * Download Template Excel untuk Pengisian Nilai Manual QA
     */
    public function downloadTemplateQa()
    {
        $path = public_path('storage/templates/template_evaluasi.xlsx');
        if (!file_exists($path)) {
            $path = storage_path('app/public/templates/template_evaluasi.xlsx');
        }

        return response()->download($path, 'template_evaluasi.xlsx');
    }

    /**
     * Import Nilai Manual QA Tahunan via File Excel (.xlsx / .csv) - Strict Match by Supplier Code
     */
    public function importQaExcel(Request $request)
    {
        $request->validate([
            'file' => 'required|file',
            'year' => 'required|integer|min:2020|max:2100',
        ]);

        $year = (int) $request->input('year');

        try {
            $file = $request->file('file');
            $extension = strtolower($file->getClientOriginalExtension());
            if (!in_array($extension, ['xlsx', 'csv', 'xls'])) {
                $extension = 'xlsx';
            }

            $rows = SimpleExcelReader::create($file->getRealPath(), $extension)->getRows();

            $approvedApplications = VendorApplication::where('status', VendorApplication::STATUS_APPROVED)
                ->with('general')
                ->latest('approved_at')
                ->get();

            // Pemetaan ketat: HANYA berdasarkan Supplier Code QAD
            $vendorMapByCode = [];
            foreach ($approvedApplications as $app) {
                $code = trim((string) ($app->qad_supplier_code ?: optional($app->general)->qad_supplier_code));
                if ($code !== '' && !isset($vendorMapByCode[strtolower($code)])) {
                    $vendorMapByCode[strtolower($code)] = $app->user_id;
                }
            }

            $settings = EvaluationSetting::getSettings();
            $aspectColumns = [
                'complain_score_avg' => [
                    'keys' => ['complain_score', 'skor_komplain'],
                    'max' => $settings->weight_complain,
                    'label' => 'Complain Score',
                ],
                'incoming_material_score_avg' => [
                    'keys' => ['incoming_material_score', 'skor_incoming'],
                    'max' => $settings->weight_incoming_material,
                    'label' => 'Incoming Material Score',
                ],
                'safety_environment_score_avg' => [
                    'keys' => ['safety_environment_score', 'skor_safety', 'skor_k3'],
                    'max' => $settings->weight_safety_environment,
                    'label' => 'Safety & Environment Score',
                ],
            ];

            $updatedCount = 0;

            DB::beginTransaction();

            foreach ($rows as $row) {
                // Ambil supplier code dari Excel
                $supplierCode = isset($row['supplier_code'])
                    ? strtolower(trim((string) $row['supplier_code']))
                    : (isset($row['kode_supplier']) ? strtolower(trim((string) $row['kode_supplier'])) : '');

                // Hanya proses jika supplier code terisi dan cocok
                if ($supplierCode === '' || !isset($vendorMapByCode[$supplierCode])) {
                    continue;
                }

                $vendorId = $vendorMapByCode[$supplierCode];

                $annual = VendorAnnualEvaluation::firstOrNew([
                    'vendor_id' => $vendorId,
                    'year' => $year,
                ]);

                foreach ($aspectColumns as $field => $config) {
                    $rawVal = null;
                    foreach ($config['keys'] as $key) {
                        if (array_key_exists($key, $row) && $row[$key] !== null && $row[$key] !== '') {
                            $rawVal = $row[$key];
                            break;
                        }
                    }

                    if ($rawVal !== null) {
                        if (!is_numeric($rawVal)) {
                            throw new \InvalidArgumentException(
                                "{$config['label']} untuk Supplier Code '{$supplierCode}' harus berupa angka."
                            );
                        }

                        $numVal = floatval($rawVal);
                        if ($numVal < 0 || $numVal > $config['max']) {
                            throw new \InvalidArgumentException(
                                "{$config['label']} untuk Supplier Code '{$supplierCode}' ({$numVal}) harus berada di antara 0 dan {$config['max']}."
                            );
                        }

                        $annual->{$field} = $numVal;
                    } elseif (!$annual->exists) {
                        $annual->{$field} = 0;
                    }
                }

                if (!$annual->exists) {
                    $annual->delivery_score_avg = $annual->delivery_score_avg ?? 0;
                    $annual->quality_score_avg = $annual->quality_score_avg ?? 0;
                    $annual->quantity_score_avg = $annual->quantity_score_avg ?? 0;
                }

                $annual->calculateFinalAndCategory($settings)->save();

                $updatedCount++;
            }

            DB::commit();

            if ($updatedCount === 0) {
                return redirect()->route('admin.evaluasi.index', ['year' => $year])
                    ->with('warning', 'Tidak ada data vendor yang cocok dengan Supplier Code pada file Excel.');
            }

            return redirect()->route('admin.evaluasi.index', ['year' => $year])
                ->with('success', "Berhasil mengimpor nilai manual QA tahun {$year} untuk {$updatedCount} vendor berdasarkan Supplier Code.");
        } catch (\Exception $e) {
            DB::rollBack();
            return redirect()->route('admin.evaluasi.index', ['year' => $year])
                ->with('error', 'Gagal mengimpor file Excel: ' . $e->getMessage());
        }
    }
}
