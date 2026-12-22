<?php

namespace App\Http\Controllers;

use App\Models\VendorAudit;
use App\Models\User;
use App\Mail\VendorAuditQuestionnaireSubmittedToQa;
use Illuminate\Support\Facades\Mail;
use App\Models\VendorAuditQuestionTemplate;
use App\Services\VendorApplicationWorkflowService;
use App\Services\VendorFileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class VendorQuestionnaireController extends Controller
{
    public function show(int $auditId): View
    {
        $audit = $this->loadAuditForVendor($auditId);

        $application = $audit->application;

        $questions = $this->questionsForAudit($audit);

        $payload = $audit->questionnaire_payload ?? [];
        $revisionNotes = $audit->status === VendorAudit::STATUS_NEED_REVISION
            ? ($audit->questionnaire_revision_notes ?? [])
            : [];

        return view('vendor.questionaire.questionnaire', [
            'audit'         => $audit,
            'application'   => $application,
            'questions'     => $questions,
            'payload'       => $payload,
            'revisionNotes' => $revisionNotes,
        ]);
    }

    public function saveDraft(Request $request, int $auditId, VendorFileService $fileService)
    {
        $audit = $this->loadAuditForVendor($auditId);

        abort_unless(
            in_array($audit->status, [
                VendorAudit::STATUS_QUESTIONNAIRE_PROGRESS,
                VendorAudit::STATUS_NEED_REVISION,
            ], true),
            422,
            'Questionnaire tidak dapat disimpan pada status ini.'
        );

        $data = $request->validate([
            'answers'                => 'nullable|array',
            'answers.*'              => 'nullable',
        ]);

        $answers = $data['answers'] ?? [];



        // Merge existing payload to not lose previous files if not re-uploaded
        $existingPayload = $audit->questionnaire_payload ?? [];
        $mergedAnswers = $this->persistTempAnswers(
            $audit,
            array_replace($existingPayload, $answers),
            $fileService
        );

        $audit->update([
            'questionnaire_payload' => $mergedAnswers,
            'status' => VendorAudit::STATUS_QUESTIONNAIRE_PROGRESS,
        ]);

        return response()->json([
            'ok'      => true,
            'message' => 'Draft questionnaire tersimpan.',
            'saved_at' => now()->toDateTimeString(),
        ]);
    }

    public function submit(Request $request, int $auditId, VendorApplicationWorkflowService $workflow, \App\Services\VendorApplicationNotificationService $notification, VendorFileService $fileService)
    {
        $audit = $this->loadAuditForVendor($auditId);

        abort_unless(
            in_array($audit->status, [
                VendorAudit::STATUS_QUESTIONNAIRE_PROGRESS,
                VendorAudit::STATUS_NEED_REVISION,
            ], true),
            422
        );

        $data = $request->validate([
            'answers' => 'nullable|array',
        ]);

        $answers = $data['answers'] ?? [];
        $existingPayload = $audit->questionnaire_payload ?? [];
        $questions = $this->questionsForAudit($audit);

        $missingErrors = [];
        foreach ($questions as $q) {
            if (!$q->is_required) {
                continue;
            }
            $val = $answers[$q->id] ?? null;
            $hasExisting = isset($existingPayload[$q->id]) && $existingPayload[$q->id] !== '' && $existingPayload[$q->id] !== [];
            $isFilled = $q->answer_type === VendorAuditQuestionTemplate::TYPE_DOCUMENT
                ? ($request->hasFile("answers.{$q->id}") || $hasExisting || (!empty($val) && $val !== ''))
                : (is_array($val) ? count($val) > 0 : trim((string) ($val ?? '')) !== '');

            if (!$isFilled) {
                $missingErrors["answers.{$q->id}"] = __('complete_all_required_questions') . ' (' . $q->question . ')';
            }
        }

        if (!empty($missingErrors)) {
            return redirect()->back()->withErrors($missingErrors)->withInput();
        }

        // Merge existing payload to not lose previous files if not re-uploaded
        $mergedAnswers = $this->persistTempAnswers(
            $audit,
            array_replace($existingPayload, $answers),
            $fileService
        );

        $isRevision = $audit->status === VendorAudit::STATUS_NEED_REVISION;

        DB::transaction(function () use ($audit, $mergedAnswers, $workflow) {
            $audit->update([
                'questionnaire_payload'        => $mergedAnswers,
                'questionnaire_submitted_at'   => now(),
                'status'                       => VendorAudit::STATUS_QUESTIONNAIRE_SUBMITTED,
            ]);

            $workflow->record(
                $audit->application,
                'questionnaire_submitted',
                Auth::user(),
                ['audit_id' => $audit->id]
            );
        });

        // 👱‍♀️ Ponytail: Notify QA and Super Admin via Service
        $notification->auditQuestionnaireSubmitted($audit, $isRevision);

        return redirect()
            ->route('vendor.audit.questionnaire', $audit->id)
            ->with('success', 'Questionnaire berhasil di-submit. Menunggu verifikasi QA.');
    }

    public function indexResults(): View
    {
        $audits = VendorAudit::whereHas('application', function ($query) {
            $query->where('user_id', Auth::id());
        })
        ->with(['application.general', 'application.qualification', 'qaLead'])
        ->latest('id')
        ->get();

        return view('vendor.audit.results', [
            'audits' => $audits,
        ]);
    }

    private function loadAuditForVendor(int $auditId): VendorAudit
    {
        $audit = VendorAudit::with([
            'application.user',
            'application.general',
            'application.categories',
        ])
            ->findOrFail($auditId);

        abort_unless(
            $audit->application->user_id === Auth::id(),
            403,
            'Anda tidak memiliki akses ke audit ini.'
        );

        abort_unless(
            $audit->audit_type === VendorAudit::TYPE_ON_DESK,
            404,
            'Audit ini bukan on-desk questionnaire.'
        );

        return $audit;
    }

    private function questionsForAudit(VendorAudit $audit)
    {
        // Ponytail: prefer form_id-based lookup. Falls back to category-based for old audits
        // (rows where questionnaire_form_id was not set during migration). Add when: all audits
        // migrated, drop the fallback.
        if ($audit->questionnaire_form_id) {
            return VendorAuditQuestionTemplate::forForm($audit->questionnaire_form_id);
        }

        $categoryIds = $audit->application->categories->pluck('category_id')->all();
        return VendorAuditQuestionTemplate::forCategories($categoryIds);
    }

    private function persistTempAnswers(VendorAudit $audit, array $answers, VendorFileService $fileService): array
    {
        $move = function ($value, string $fieldKey) use (&$move, $audit, $fileService) {
            if (is_array($value)) {
                return array_map(fn ($item) => $move($item, $fieldKey), $value);
            }

            if (!is_string($value) || trim($value) === '') {
                return $value;
            }

            $path = trim($value);
            if (preg_match('/storage\/(temp_vendor\/.+)$/', $path, $matches)) {
                $path = $matches[1];
            }
            $path = ltrim($path, '/');

            if (!str_starts_with($path, 'temp_vendor/')) {
                return $value;
            }

            $stored = $fileService->storeFromTempPath(
                $audit->application,
                $path,
                'vendor_docs/audit/' . $audit->id,
                'audit_questionnaire',
                $fieldKey,
                $audit->id,
                Auth::user()
            );

            return $stored ?? $value;
        };

        foreach ($answers as $key => $value) {
            $answers[$key] = $move($value, (string) $key);
        }

        return $answers;
    }
}
