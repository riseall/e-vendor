<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VendorApplication;
use App\Models\VendorAudit;
use App\Models\VendorAuditQuestionTemplate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class VendorAuditApprovalAndExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');
        $this->prepareSchema();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (['audit-list', 'audit-verify', 'audit-result', 'audit-verify-manager', 'supplier-detail'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }
    }

    protected function prepareSchema(): void
    {
        foreach ([
            'database/migrations/2014_10_12_000000_create_users_table.php',
            'database/migrations/2026_03_27_160604_create_permission_tables.php',
            'database/migrations/2026_10_26_000001_add_locale_to_users_table.php',
        ] as $path) {
            $this->artisan('migrate', ['--path' => $path, '--realpath' => false]);
        }

        if (!Schema::hasTable('vendor_applications')) {
            Schema::create('vendor_applications', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('type')->default('initial');
                $table->string('requalification_reason')->nullable();
                $table->string('application_number')->nullable();
                $table->string('status')->default('draft');
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->date('valid_until')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('vendor_application_activity_logs')) {
            Schema::create('vendor_application_activity_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('application_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('action');
                $table->string('status_before')->nullable();
                $table->string('status_after')->nullable();
                $table->string('ip_address')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('vendor_application_generals')) {
            Schema::create('vendor_application_generals', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('application_id');
                $table->string('nama_perusahaan')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('vendor_application_categories')) {
            Schema::create('vendor_application_categories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('application_id');
                $table->unsignedInteger('category_id');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('vendor_audit_questionnaire_forms')) {
            Schema::create('vendor_audit_questionnaire_forms', function (Blueprint $table) {
                $table->id();
                $table->string('title')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('vendor_audit_question_templates')) {
            Schema::create('vendor_audit_question_templates', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('form_id')->nullable();
                $table->unsignedInteger('category_id')->nullable();
                $table->string('section')->nullable();
                $table->text('question');
                $table->string('answer_type');
                $table->json('options')->nullable();
                $table->integer('weight')->default(0);
                $table->boolean('is_required')->default(false);
                $table->string('depends_on_question_code')->nullable();
                $table->boolean('is_active')->default(true);
                $table->integer('order')->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('vendor_audits')) {
            Schema::create('vendor_audits', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vendor_application_id');
                $table->unsignedBigInteger('vendor_qualification_id')->nullable();
                $table->unsignedBigInteger('questionnaire_form_id')->nullable();
                $table->string('audit_type');
                $table->string('status');
                $table->timestamp('questionnaire_submitted_at')->nullable();
                $table->json('questionnaire_payload')->nullable();
                $table->json('questionnaire_revision_notes')->nullable();
                $table->string('audit_result_path')->nullable();
                $table->string('audit_result_category')->nullable();
                $table->text('summary')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->unsignedBigInteger('manager_approved_by')->nullable();
                $table->timestamp('manager_approved_at')->nullable();
                $table->text('manager_note')->nullable();
                $table->unsignedBigInteger('qa_lead_id')->nullable();
                $table->string('qa_lead_name')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function test_qa_approve_goes_to_pending_manager_and_manager_approve_completes_application(): void
    {
        Mail::fake();

        $vendor = User::factory()->create(['username' => 'vendor_test']);
        $qaUser = User::factory()->create(['username' => 'qa_test']);
        $qaUser->givePermissionTo(['audit-list', 'audit-verify', 'audit-result']);

        $managerUser = User::factory()->create(['username' => 'manager_test']);
        $managerUser->givePermissionTo(['audit-list', 'audit-verify-manager']);

        $application = VendorApplication::create([
            'user_id'            => $vendor->id,
            'application_number' => 'APP-TEST-001',
            'status'             => VendorApplication::STATUS_AUDIT_REQUIRED,
        ]);

        $question = VendorAuditQuestionTemplate::create([
            'section'     => json_encode(['id' => 'I. Mutu']),
            'question'    => json_encode(['id' => 'Apakah ada ISO 9001?']),
            'answer_type' => VendorAuditQuestionTemplate::TYPE_YES_NO,
            'is_required' => true,
            'is_active'   => true,
            'order'       => 1,
        ]);

        $audit = VendorAudit::create([
            'vendor_application_id' => $application->id,
            'audit_type'            => VendorAudit::TYPE_ON_DESK,
            'status'                => VendorAudit::STATUS_QUESTIONNAIRE_SUBMITTED,
            'questionnaire_payload' => [$question->id => 'yes'],
            'qa_lead_id'            => $qaUser->id,
            'created_by'            => $qaUser->id,
        ]);

        // 1. QA approves On-Desk -> audit becomes pending_manager, application stays audit_required
        $this->actingAs($qaUser)
            ->post(route('qa.audit.questionnaire.verify', $audit->id), [
                'verdict' => 'approved',
                'summary' => 'Lengkap sesuai standar',
            ])
            ->assertRedirect();

        $audit->refresh();
        $application->refresh();
        $this->assertSame(VendorAudit::STATUS_PENDING_MANAGER, $audit->status);
        $this->assertSame(VendorApplication::STATUS_AUDIT_REQUIRED, $application->status);

        // 2. Non-manager cannot approve Level 2
        $this->actingAs($qaUser)
            ->post(route('qa.audit.manager.approve', $audit->id), ['manager_note' => 'Test'])
            ->assertStatus(403);

        // 3. Manager approves Level 2 -> audit completed, application approved (Supplier Terekomendasi)
        $this->actingAs($managerUser)
            ->post(route('qa.audit.manager.approve', $audit->id), ['manager_note' => 'Disetujui Manager'])
            ->assertRedirect();

        $audit->refresh();
        $application->refresh();
        $this->assertSame(VendorAudit::STATUS_COMPLETED, $audit->status);
        $this->assertSame($managerUser->id, $audit->manager_approved_by);
        $this->assertSame('Disetujui Manager', $audit->manager_note);
        $this->assertSame(VendorApplication::STATUS_APPROVED, $application->status);

        // 4. Download Excel & Print PDF routes work
        $this->withoutMiddleware([
            \Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect::class,
            \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter::class,
        ]);

        $this->actingAs($qaUser)
            ->get(route('qa.audit.questionnaire.download', $audit->id))
            ->assertStatus(200);

        $this->actingAs($qaUser)
            ->get(route('qa.audit.questionnaire.print', $audit->id))
            ->assertStatus(200)
            ->assertSee('Apakah ada ISO 9001?')
            ->assertSee('Lengkap sesuai standar');
    }
}
