<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\VendorApplication;
use App\Models\VendorAudit;
use App\Models\VendorAuditFinding;
use App\Models\VendorAuditQuestionnaireForm;
use App\Services\VendorApplicationNotificationService;
use App\Mail\VendorAuditResultNotification;
use App\Mail\VendorAuditOnDeskNotification;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Illuminate\Support\Facades\Mail;
use App\Services\VendorApplicationWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class VendorAuditController extends Controller
{

    private const STATUS_OPTIONS = [
        'all'             => 'Semua Status',
        'active'          => 'Perlu Tindakan (Audit Aktif)',
        'scheduled'       => 'Baru Terjadwal',
        'in_progress'     => 'Berjalan',
        'need_revision'   => 'Perlu Revisi',
        'pending_manager' => 'Menunggu Approval Manager',
        'completed'       => 'Selesai',
        'rejected'        => 'Ditolak',
    ];

    /* ──────────────────────────────────────────────────────────────────
     |  INDEX – daftar semua audit (QA)
     * ────────────────────────────────────────────────────────────────*/
    public function index(Request $request): View
    {
        $this->authorizeQaAccess();

        $status = $request->input('status', 'all');
        if (!array_key_exists($status, self::STATUS_OPTIONS)) {
            $status = 'all';
        }

        $type   = $request->input('type', 'all');
        $search = trim((string) $request->input('q', ''));

        $query = VendorAudit::query()
            ->with(['application.general', 'application.user', 'qualification', 'managerApprover'])
            ->latest();

        if ($status === 'active') {
            $query->whereIn('status', ['scheduled', 'in_progress', 'need_revision', 'pending_manager']);
        } elseif ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($type !== 'all') {
            $query->where('audit_type', $type);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->whereHas('application', function ($app) use ($search) {
                    $app->where('application_number', 'like', "%{$search}%")
                        ->orWhereHas('general', function ($g) use ($search) {
                            $g->where('nama_perusahaan', 'like', "%{$search}%");
                        })
                        ->orWhereHas('user', function ($u) use ($search) {
                            $u->where('name', 'like', "%{$search}%")
                                ->orWhere('email', 'like', "%{$search}%");
                        });
                });
            });
        }

        $audits = $query->paginate(10)->withQueryString();

        $countByType = [
            'on_desk' => (clone $query)->where('audit_type', 'on_desk')->count(),
            'on_site' => (clone $query)->where('audit_type', 'on_site')->count(),
        ];

        $countByStatus = [
            'scheduled'  => VendorAudit::where('status', VendorAudit::STATUS_SCHEDULED)->count(),
            'in_progress' => VendorAudit::whereIn('status', [
                VendorAudit::STATUS_QUESTIONNAIRE_PROGRESS,
                VendorAudit::STATUS_QUESTIONNAIRE_SUBMITTED,
                VendorAudit::STATUS_SCHEDULE_PROPOSED,
                VendorAudit::STATUS_SCHEDULE_CONFIRMED,
                VendorAudit::STATUS_IN_PROGRESS,
            ])->count(),
            'need_revision' => VendorAudit::where('status', VendorAudit::STATUS_NEED_REVISION)->count(),
            'completed' => VendorAudit::where('status', VendorAudit::STATUS_COMPLETED)->count(),
        ];

        $pendingApplications = VendorApplication::query()
            ->whereIn('status', [VendorApplication::STATUS_AUDIT_REQUIRED, VendorApplication::STATUS_RISK_ASSESSED])
            ->whereDoesntHave('audits', function ($q) {
                $q->whereNotIn('status', [VendorAudit::STATUS_COMPLETED, VendorAudit::STATUS_REJECTED]);
            })
            ->with(['general', 'user', 'qualification'])
            ->get();

        return view('admin.audit.index', [
            'audits'              => $audits,
            'status'              => $status,
            'type'                => $type,
            'search'              => $search,
            'statusOptions'       => self::STATUS_OPTIONS,
            'countByType'         => $countByType,
            'countByStatus'       => $countByStatus,
            'pendingApplications' => $pendingApplications,
        ]);
    }

    /* ──────────────────────────────────────────────────────────────────
     |  CREATE / SHOW – QA setup audit (jadwal, tim, dsb)
     * ────────────────────────────────────────────────────────────────*/
    public function create(int $applicationId): View
    {
        $this->authorizeQaAccess();

        $application = VendorApplication::with([
            'user',
            'general',
            'categories',
            'qualification',
        ])
            ->findOrFail($applicationId);

        abort_unless(
            in_array($application->status, [
                VendorApplication::STATUS_AUDIT_REQUIRED,
                VendorApplication::STATUS_RISK_ASSESSED,
            ], true),
            403,
            'Audit hanya dapat dimulai setelah status audit_required.'
        );

        $activeAudit = $application->audits()
            ->whereNotIn('status', [VendorAudit::STATUS_COMPLETED, VendorAudit::STATUS_REJECTED])
            ->latest()
            ->first();

        $questionnaireForms = VendorAuditQuestionnaireForm::optionsForMaterial()->values();

        return view('admin.audit.create', [
            'application'       => $application,
            'activeAudit'       => $activeAudit,
            'questionnaireForms'=> $questionnaireForms,
            'qaUsers'           => $this->qaUsers(),
        ]);
    }

    public function show(int $auditId): View
    {
        $this->authorizeQaAccess();

        $audit = VendorAudit::with([
            'application.user',
            'application.general',
            'application.categories',
            'application.qualification',
            'questionnaireForm',
            'qaLead',
            'managerApprover',
        ])
            ->findOrFail($auditId);

        $progress = $audit->progressPercent();
        $questions = $audit->audit_type === VendorAudit::TYPE_ON_DESK
            ? $this->loadOnDeskQuestions($audit)
            : collect();
        $revisionHistory = $this->auditRevisionHistory($audit);

        return view('admin.audit.show', [
            'audit'           => $audit,
            'progress'        => $progress,
            'application'     => $audit->application,
            'questions'       => $questions,
            'revisionHistory' => $revisionHistory,
        ]);
    }

    /* ──────────────────────────────────────────────────────────────────
     |  STORE – QA membuat audit row dari hasil risk assessment
     * ────────────────────────────────────────────────────────────────*/
    public function store(Request $request, int $applicationId, VendorApplicationWorkflowService $workflow, VendorApplicationNotificationService $notification)
    {
        $this->authorizeQaAccess();

        $application = VendorApplication::with('qualification')->findOrFail($applicationId);

        abort_unless(
            in_array($application->status, [
                VendorApplication::STATUS_AUDIT_REQUIRED,
                VendorApplication::STATUS_RISK_ASSESSED,
            ], true),
            403
        );

        $qualification = $application->qualification;
        abort_unless($qualification, 404, 'Risk assessment belum dilakukan.');

        $auditType = $qualification->audit_type;
        abort_unless($auditType, 422, 'Tipe audit tidak ditemukan dari risk assessment.');

        // Validasi berbeda untuk on_desk vs on_site
        if ($auditType === VendorAudit::TYPE_ON_SITE) {
            $data = $request->validate([
                'confirmed_schedule_at' => 'required|date',
                'audit_location'        => 'required|string|max:255',
                'audit_agenda'          => 'required|string|max:500',
                'auditor_team'          => 'required|array|min:1',
                'auditor_team.*.name'   => 'required|string|max:120',
                'auditor_team.*.role'   => 'required|string|max:80',
                'qa_lead'               => 'nullable|string|max:120',
                'qa_lead_id'            => 'nullable',
                'summary'               => 'nullable|string|max:1000',
            ]);
        } else {
            // Ponytail: on_desk wajib pilih form questionnaire. Add when: butuh form berbeda per
            // kategori material, ganti Rule::exists ke scope material_type.
            $data = $request->validate([
                'questionnaire_form_id' => 'required|exists:vendor_audit_questionnaire_forms,id',
                'qa_lead'               => 'nullable|string|max:120',
                'qa_lead_id'            => 'nullable',
                'summary'               => 'nullable|string|max:1000',
            ]);
        }

        $qaLeadText = $data['qa_lead'] ?? $request->input('qa_lead');
        $qaLeadUser = null;
        if (!empty($qaLeadText)) {
            $qaLeadUser = User::where('name', $qaLeadText)->first();
        } elseif (!empty($data['qa_lead_id'])) {
            $qaLeadUser = User::find($data['qa_lead_id']);
            $qaLeadText = $qaLeadUser?->name;
        }

        $audit = DB::transaction(function () use ($application, $qualification, $auditType, $data, $qaLeadText, $qaLeadUser, $workflow) {
            $payload = [
                'vendor_application_id'   => $application->id,
                'vendor_qualification_id' => $qualification->id,
                'audit_type'              => $auditType,
                'status'                  => $auditType === VendorAudit::TYPE_ON_DESK
                    ? VendorAudit::STATUS_QUESTIONNAIRE_PROGRESS
                    : VendorAudit::STATUS_IN_PROGRESS,
                'qa_lead_id'              => $qaLeadUser?->id ?? Auth::id(),
                'created_by'              => Auth::id(),
            ];

            if (\Illuminate\Support\Facades\Schema::hasColumn('vendor_audits', 'qa_lead_name')) {
                $payload['qa_lead_name'] = $qaLeadText;
            }

            if ($auditType === VendorAudit::TYPE_ON_SITE) {
                $payload = array_merge($payload, [
                    'confirmed_schedule_at' => Carbon::parse($data['confirmed_schedule_at'])->toDateTimeString(),
                    'audit_location'        => $data['audit_location'],
                    'audit_agenda'          => $data['audit_agenda'],
                    'auditor_team'          => $data['auditor_team'],
                    'summary'               => $data['summary'] ?? null,
                ]);
            } else {
                $payload = array_merge($payload, [
                    'questionnaire_form_id' => $data['questionnaire_form_id'],
                    'summary'               => $data['summary'] ?? null,
                ]);
            }

            $audit = VendorAudit::create($payload);


            $workflow->record(
                $application,
                $auditType === VendorAudit::TYPE_ON_DESK
                    ? 'audit_on_desk_started'
                    : 'audit_on_site_started',
                Auth::user(),
                ['audit_id' => $audit->id, 'audit_type' => $auditType]
            );

            return $audit;
        });

        if ($audit->audit_type === VendorAudit::TYPE_ON_SITE) {
            $notification->auditOnSiteScheduled($audit);
        }

        return redirect()
            ->route('qa.audit.show', $audit->id)
            ->with('success', 'Audit berhasil dibuat. Status: ' . $audit->status . '.');
    }

    /* ──────────────────────────────────────────────────────────────────
     |  VERIFY QUESTIONNAIRE (On Desk)
     * ────────────────────────────────────────────────────────────────*/
    public function verifyQuestionnaire(Request $request, int $auditId, VendorApplicationWorkflowService $workflow, VendorApplicationNotificationService $notification)
    {
        $this->authorizeQaAccess();

        $audit = VendorAudit::with('application')->findOrFail($auditId);
        abort_unless($audit->audit_type === VendorAudit::TYPE_ON_DESK, 404);
        abort_unless(
            in_array($audit->status, [
                VendorAudit::STATUS_QUESTIONNAIRE_SUBMITTED
            ], true),
            422,
            'Questionnaire belum di-submit vendor.'
        );

        $data = $request->validate([
            'verdict'          => 'required|in:approved,rejected,need_revision',
            'revision_notes'   => 'nullable|array',
            'revision_notes.*' => 'nullable|string|max:1000',
            'summary'          => 'nullable|string|max:1000',
        ]);

        DB::transaction(function () use ($audit, $data, $workflow) {
            $categoryMap = [
                'approved' => 'terekomendasi',
                'rejected' => 'tdk_rekomendasi',
            ];
            $isNeedRevision = $data['verdict'] === 'need_revision';
            $status = $isNeedRevision ? VendorAudit::STATUS_NEED_REVISION : VendorAudit::STATUS_PENDING_MANAGER;
            $category = $categoryMap[$data['verdict']] ?? $audit->audit_result_category;
            $revisionNotes = array_values(array_filter(array_map(function ($note) {
                return is_string($note) ? trim($note) : '';
            }, $data['revision_notes'] ?? [])));

            $audit->update([
                'status'                       => $status,
                'audit_result_category'        => $category,
                'questionnaire_revision_notes' => $isNeedRevision
                    ? ($revisionNotes ?: null)
                    : $audit->questionnaire_revision_notes,
                'summary'                      => $data['summary'] ?? $audit->summary,
                'manager_approved_by'          => null,
                'manager_approved_at'          => null,
            ]);

            $application = $audit->application;

            if ($isNeedRevision) {
                $workflow->record($application, 'audit_on_desk_need_revision', Auth::user(), [
                    'audit_id' => $audit->id,
                    'notes'    => $revisionNotes ?: null,
                ]);
            } else {
                $workflow->record($application, 'audit_on_desk_pending_manager', Auth::user(), [
                    'audit_id' => $audit->id,
                    'verdict'  => $data['verdict'],
                    'category' => $category,
                ]);
            }
        });

        $freshStatus = $audit->fresh()->status;
        if ($freshStatus === VendorAudit::STATUS_NEED_REVISION) {
            $notification->auditQuestionnaireVerified($audit);
        } elseif ($freshStatus === VendorAudit::STATUS_PENDING_MANAGER) {
            $notification->auditAwaitingManagerApproval($audit);
        }

        return redirect()
            ->route('qa.audit.show', $audit->id)
            ->with('success', $audit->fresh()->status === VendorAudit::STATUS_NEED_REVISION
                ? 'Questionnaire dikembalikan ke vendor untuk revisi.'
                : 'Hasil verifikasi questionnaire disimpan dan menunggu persetujuan Manager.');
    }

    public function storeResult(
        Request $request,
        int $auditId,
        VendorApplicationWorkflowService $workflow,
        VendorApplicationNotificationService $notification
    )
    {
        $this->authorizeQaAccess();

        $audit = VendorAudit::with('application')->findOrFail($auditId);
        abort_unless($audit->audit_type === VendorAudit::TYPE_ON_SITE, 404);
        abort_unless(
            in_array($audit->status, [
                VendorAudit::STATUS_SCHEDULE_CONFIRMED,
                VendorAudit::STATUS_IN_PROGRESS
            ], true) || (
                $audit->status === VendorAudit::STATUS_COMPLETED
                && $audit->audit_result_category === 'on_hold'
            ),
            422
        );

        $rules = [
            'audit_result_category' => 'required|in:terekomendasi,tdk_rekomendasi,on_hold',
            'summary'               => 'required|string|max:2000',
        ];
        $rules['audit_result_file'] = ($audit->audit_result_path ? 'nullable|' : 'required|') . 'file|mimes:pdf,jpg,jpeg,png|max:10240';

        $data = $request->validate($rules);

        $path = $audit->audit_result_path;
        if ($request->hasFile('audit_result_file')) {
            if ($audit->audit_result_path && Storage::disk('public')->exists($audit->audit_result_path)) {
                Storage::disk('public')->delete($audit->audit_result_path);
            }
            $path = $request->file('audit_result_file')->store('audit-results', 'public');
        }

        DB::transaction(function () use ($audit, $data, $path, $workflow) {
            $audit->update([
                'audit_result_path'     => $path,
                'audit_result_category' => $data['audit_result_category'],
                'summary'               => $data['summary'],
                'status'                => VendorAudit::STATUS_PENDING_MANAGER,
                'manager_approved_by'   => null,
                'manager_approved_at'   => null,
            ]);

            $workflow->record(
                $audit->application,
                'audit_on_site_pending_manager',
                Auth::user(),
                [
                    'audit_id' => $audit->id,
                    'category' => $data['audit_result_category'],
                    'reason'   => $data['summary'] ?? null,
                ]
            );
        });

        $notification->auditAwaitingManagerApproval($audit);

        return redirect()
            ->route('qa.audit.show', $audit->id)
            ->with('success', 'Hasil audit berhasil diunggah dan diteruskan untuk persetujuan Manager.');
    }

    public function managerApprove(
        Request $request,
        int $auditId,
        VendorApplicationWorkflowService $workflow,
        VendorApplicationNotificationService $notification
    ) {
        $user = Auth::user();
        abort_unless($user && $user->can('audit-verify-manager'), 403);

        $audit = VendorAudit::with('application')->findOrFail($auditId);
        abort_unless(
            $audit->status === VendorAudit::STATUS_PENDING_MANAGER,
            422,
            'Audit tidak dalam status menunggu persetujuan Manager.'
        );

        $data = $request->validate([
            'manager_note' => 'nullable|string|max:2000',
        ]);

        $category = $audit->audit_result_category ?: 'terekomendasi';
        $newAuditStatus = VendorAudit::STATUS_COMPLETED;
        $newAppStatus = VendorApplication::STATUS_APPROVED;
        $transitionReason = 'audit_final_approved';
        $attributes = [
            'approved_by' => $user->id,
            'approved_at' => now(),
            'valid_until' => now()->addYears(5)->toDateString(),
        ];

        if ($category === 'tdk_rekomendasi') {
            $newAuditStatus = VendorAudit::STATUS_REJECTED;
            $newAppStatus = VendorApplication::STATUS_REJECTED;
            $transitionReason = 'audit_final_rejected';
            $attributes = [];
        } elseif ($category === 'on_hold') {
            $newAuditStatus = VendorAudit::STATUS_COMPLETED;
            $newAppStatus = VendorApplication::STATUS_ON_HOLD;
            $transitionReason = 'audit_final_on_hold';
            $attributes = [];
        }

        DB::transaction(function () use ($audit, $data, $user, $workflow, $newAuditStatus, $newAppStatus, $transitionReason, $attributes) {
            $audit->update([
                'status'              => $newAuditStatus,
                'completed_at'        => now(),
                'manager_approved_by' => $user->id,
                'manager_approved_at' => now(),
                'manager_note'        => $data['manager_note'] ?? null,
            ]);

            $workflow->transition(
                $audit->application,
                $newAppStatus,
                $transitionReason,
                $attributes,
                $user,
                [
                    'audit_id'     => $audit->id,
                    'manager_note' => $data['manager_note'] ?? null,
                ]
            );
        });

        if ($audit->isOnDesk()) {
            $notification->auditQuestionnaireVerified($audit);
        } else {
            $notification->auditOnSiteResult($audit);
        }

        return redirect()
            ->route('qa.audit.show', $audit->id)
            ->with('success', 'Persetujuan Manager berhasil disimpan dan status permohonan vendor diperbarui.');
    }

    public function managerReject(
        Request $request,
        int $auditId,
        VendorApplicationWorkflowService $workflow
    ) {
        $user = Auth::user();
        abort_unless($user && $user->can('audit-verify-manager'), 403);

        $audit = VendorAudit::with('application')->findOrFail($auditId);
        abort_unless(
            $audit->status === VendorAudit::STATUS_PENDING_MANAGER,
            422,
            'Audit tidak dalam status menunggu persetujuan Manager.'
        );

        $data = $request->validate([
            'manager_note' => 'required|string|max:2000',
        ]);

        $returnStatus = $audit->isOnDesk()
            ? VendorAudit::STATUS_QUESTIONNAIRE_SUBMITTED
            : VendorAudit::STATUS_IN_PROGRESS;

        DB::transaction(function () use ($audit, $data, $user, $workflow, $returnStatus) {
            $audit->update([
                'status'              => $returnStatus,
                'completed_at'        => null,
                'manager_approved_by' => null,
                'manager_approved_at' => null,
                'manager_note'        => $data['manager_note'],
            ]);

            $workflow->record(
                $audit->application,
                'audit_manager_rejected',
                $user,
                [
                    'audit_id' => $audit->id,
                    'notes'    => [$data['manager_note']],
                ]
            );
        });

        $notification->auditAwaitingManagerApproval($audit);

        return redirect()
            ->route('qa.audit.show', $audit->id)
            ->with('success', 'Hasil audit dikembalikan ke QA / Apoteker untuk ditinjau ulang.');
    }

    public function downloadQuestionnaire(int $auditId)
    {
        $this->authorizeAuditViewAccess();

        $audit = VendorAudit::with([
            'application.user',
            'application.general',
            'application.categories',
            'questionnaireForm',
        ])->findOrFail($auditId);
        abort_unless($audit->audit_type === VendorAudit::TYPE_ON_DESK, 404);

        $questions = $this->loadOnDeskQuestions($audit);
        $payload = $audit->questionnaire_payload ?? [];
        $fileName = 'kuesioner-audit-' . ($audit->application->application_number ?: $audit->id) . '.xlsx';
        $safeFileName = preg_replace('/[^A-Za-z0-9\-_\.]/', '-', $fileName);

        $writer = SimpleExcelWriter::streamDownload($safeFileName);
        foreach ($questions as $index => $q) {
            $val = $payload[$q->id] ?? null;
            if ($q->answer_type === \App\Models\VendorAuditQuestionTemplate::TYPE_DOCUMENT) {
                $answerText = $val
                    ? collect((array) $val)->map(function ($p) use ($audit) {
                        return route('registrasi.files.show', [
                            'application' => $audit->vendor_application_id,
                            'file' => \Illuminate\Support\Facades\Crypt::encryptString($p),
                        ]);
                    })->implode(', ')
                    : '-';
            } elseif (is_array($val)) {
                $answerText = implode(', ', $val);
            } else {
                $answerText = ($val !== null && $val !== '') ? (string) $val : '-';
                $detailVal = $payload["{$q->id}_detail"] ?? null;
                if (is_string($detailVal) && trim($detailVal) !== '') {
                    $answerText .= ' (' . trim($detailVal) . ')';
                }
            }

            $writer->addRow([
                'No'             => $index + 1,
                'Bagian'         => $q->section ?: 'General',
                'Pertanyaan'     => $q->question,
                'Jawaban Vendor' => $answerText,
            ]);
        }

        return $writer->toBrowser();
    }

    public function printQuestionnaire(Request $request, int $auditId): View
    {
        $this->authorizeAuditViewAccess();

        $lang = $request->query('lang');
        if (is_string($lang) && in_array($lang, ['id', 'en', 'zh'], true)) {
            app()->setLocale($lang);
        }

        $audit = VendorAudit::with([
            'application.user',
            'application.general',
            'application.categories',
            'questionnaireForm',
            'qaLead',
            'managerApprover',
        ])->findOrFail($auditId);
        abort_unless($audit->audit_type === VendorAudit::TYPE_ON_DESK, 404);

        return view('admin.audit.print-questionnaire', [
            'audit'           => $audit,
            'application'     => $audit->application,
            'questions'       => $this->loadOnDeskQuestions($audit),
            'revisionHistory' => $this->auditRevisionHistory($audit),
        ]);
    }

    private function loadOnDeskQuestions(VendorAudit $audit)
    {
        if ($audit->questionnaire_form_id) {
            return \App\Models\VendorAuditQuestionTemplate::forForm($audit->questionnaire_form_id);
        }

        $categoryIds = $audit->application->categories->pluck('category_id')->all();
        return \App\Models\VendorAuditQuestionTemplate::forCategories($categoryIds);
    }

    private function auditRevisionHistory(VendorAudit $audit)
    {
        return $audit->application->activityLogs()
            ->whereIn('action', ['audit_on_desk_need_revision', 'audit_manager_rejected'])
            ->with('user')
            ->latest()
            ->get()
            ->filter(function ($log) use ($audit) {
                $meta = $log->metadata ?? [];
                return isset($meta['audit_id']) && (int) $meta['audit_id'] === (int) $audit->id;
            })
            ->values();
    }

    private function qaUsers()
    {
        return User::permission('audit-list')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);
    }

    private function authorizeQaAccess(): void
    {
        $user = Auth::user();
        abort_unless($user && $user->can('audit-list'), 403);
    }

    private function authorizeAuditViewAccess(): void
    {
        $user = Auth::user();
        abort_unless($user && ($user->can('audit-list') || $user->can('supplier-detail')), 403);
    }
}
