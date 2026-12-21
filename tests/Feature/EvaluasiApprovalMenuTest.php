<?php

namespace Tests\Feature;

use App\Mail\VendorAnnualEvaluationApprovedMail;
use App\Mail\VendorAnnualEvaluationAwaitingGmApprovalMail;
use App\Mail\VendorAnnualEvaluationAwaitingVerificationMail;
use App\Models\EvaluationSetting;
use App\Models\User;
use App\Models\VendorAnnualEvaluation;
use App\Models\VendorApplication;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class EvaluasiApprovalMenuTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        URL::forceRootUrl('http://localhost');
        $this->prepareSchema();
        $this->seedPermissionsAndRoles();
    }

    protected function prepareSchema(): void
    {
        $migrationPaths = [
            'database/migrations/2014_10_12_000000_create_users_table.php',
            'database/migrations/2026_03_27_160604_create_permission_tables.php',
            'database/migrations/2026_08_05_000003_create_evaluation_settings_table.php',
            'database/migrations/2026_10_26_000001_add_locale_to_users_table.php',
        ];

        foreach ($migrationPaths as $path) {
            $this->artisan('migrate', ['--path' => $path]);
        }

        if (!Schema::hasTable('vendor_applications')) {
            Schema::create('vendor_applications', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->string('qad_supplier_code')->nullable();
                $table->string('application_number', 30)->nullable();
                $table->string('status', 30)->default('draft');
                $table->timestamp('submitted_at')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (!Schema::hasTable('vendor_application_generals')) {
            Schema::create('vendor_application_generals', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('application_id');
                $table->string('nama_perusahaan')->nullable();
                $table->string('qad_supplier_code')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('vendor_audits')) {
            Schema::create('vendor_audits', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vendor_application_id');
                $table->string('audit_type', 20);
                $table->string('status', 40)->default('scheduled');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('vendor_evaluations')) {
            Schema::create('vendor_evaluations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vendor_id');
                $table->integer('month');
                $table->integer('year');
                $table->decimal('delivery_score', 5, 2)->default(0);
                $table->decimal('quality_score', 5, 2)->default(0);
                $table->decimal('quantity_score', 5, 2)->default(0);
                $table->decimal('complain_score', 5, 2)->default(0);
                $table->decimal('incoming_material_score', 5, 2)->default(0);
                $table->decimal('safety_environment_score', 5, 2)->default(0);
                $table->decimal('total_score', 5, 2)->default(0);
                $table->string('category', 20)->default('BAIK');
                $table->text('notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('vendor_annual_evaluations')) {
            Schema::create('vendor_annual_evaluations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vendor_id');
                $table->integer('year');
                $table->decimal('delivery_score_avg', 5, 2)->default(0);
                $table->decimal('quality_score_avg', 5, 2)->default(0);
                $table->decimal('quantity_score_avg', 5, 2)->default(0);
                $table->decimal('complain_score_avg', 5, 2)->default(0);
                $table->decimal('incoming_material_score_avg', 5, 2)->default(0);
                $table->decimal('safety_environment_score_avg', 5, 2)->default(0);
                $table->decimal('final_score', 5, 2)->default(0);
                $table->string('category', 20)->default('BAIK');
                $table->string('status', 30)->default('draft');
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('manager_approved_by')->nullable();
                $table->timestamp('manager_approved_at')->nullable();
                $table->text('manager_notes')->nullable();
                $table->unsignedBigInteger('gm_approved_by')->nullable();
                $table->timestamp('gm_approved_at')->nullable();
                $table->text('gm_notes')->nullable();
                $table->boolean('has_score_drop_alert')->default(false);
                $table->boolean('has_consecutive_low_alert')->default(false);
                $table->string('decision_status')->default('none');
                $table->timestamps();
            });
        }
    }

    protected function seedPermissionsAndRoles(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach ([
            'evaluasi-list',
            'evaluasi-create',
            'evaluasi-verify-manager',
            'evaluasi-approve-gm',
        ] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $roleManager = Role::firstOrCreate(['name' => 'Manager', 'guard_name' => 'web']);
        $roleGm = Role::firstOrCreate(['name' => 'General Manager', 'guard_name' => 'web']);
        $roleQa = Role::firstOrCreate(['name' => 'Quality Assurance', 'guard_name' => 'web']);
        $roleProc = Role::firstOrCreate(['name' => 'Procurement', 'guard_name' => 'web']);

        $roleManager->givePermissionTo(['evaluasi-list', 'evaluasi-verify-manager']);
        $roleGm->givePermissionTo(['evaluasi-list', 'evaluasi-approve-gm']);
        $roleQa->givePermissionTo(['evaluasi-list', 'evaluasi-create']);
        $roleProc->givePermissionTo(['evaluasi-list', 'evaluasi-verify-manager', 'evaluasi-approve-gm']);

        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_11_28_000001_add_evaluasi_approval_list_permission.php',
        ]);
        $this->artisan('migrate', [
            '--path' => 'database/migrations/2026_12_11_000001_add_evaluasi_notification_permissions_and_sync_roles.php',
        ]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        EvaluationSetting::getSettings();
    }

    protected function makeUser(string $name, string $roleName = null): User
    {
        $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $name)) . '_' . uniqid();
        $user = User::create([
            'name' => $name,
            'username' => $slug,
            'email' => $slug . '@example.com',
            'password' => bcrypt('secret'),
            'locale' => 'id',
        ]);

        if ($roleName) {
            $user->assignRole($roleName);
        }

        return $user;
    }

    protected function makeAnnualEvaluation(User $vendor, int $year = 2026, string $status = 'draft', bool $withAlert = false): VendorAnnualEvaluation
    {
        VendorApplication::create([
            'user_id' => $vendor->id,
            'qad_supplier_code' => 'SUP-' . $vendor->id,
            'status' => 'approved',
            'approved_at' => now(),
        ]);

        return VendorAnnualEvaluation::create([
            'vendor_id' => $vendor->id,
            'year' => $year,
            'delivery_score_avg' => 18.00,
            'quality_score_avg' => 18.00,
            'quantity_score_avg' => 18.00,
            'complain_score_avg' => 12.00,
            'incoming_material_score_avg' => 12.00,
            'safety_environment_score_avg' => 8.00,
            'final_score' => 86.00,
            'category' => 'BAIK',
            'status' => $status,
            'has_score_drop_alert' => $withAlert,
            'has_consecutive_low_alert' => false,
            'decision_status' => 'none',
        ]);
    }

    public function test_migration_assigns_approval_list_permission_only_to_approver_and_admin_roles()
    {
        $superAdmin = Role::findByName('Super Admin');
        $manager = Role::findByName('Manager');
        $gm = Role::findByName('General Manager');
        $procurement = Role::findByName('Procurement');
        $qa = Role::findByName('Quality Assurance');

        $this->assertTrue($superAdmin->hasPermissionTo('evaluasi-approval-list'));
        $this->assertFalse($superAdmin->hasPermissionTo('notify-evaluasi-gm'));
        $this->assertFalse($superAdmin->hasPermissionTo('notify-evaluasi-manager'));

        $this->assertTrue($manager->hasPermissionTo('evaluasi-approval-list'));
        $this->assertTrue($manager->hasPermissionTo('notify-evaluasi-manager'));
        $this->assertFalse($manager->hasPermissionTo('notify-evaluasi-gm'));

        $this->assertTrue($gm->hasPermissionTo('evaluasi-approval-list'));
        $this->assertTrue($gm->hasPermissionTo('notify-evaluasi-gm'));
        $this->assertFalse($gm->hasPermissionTo('notify-evaluasi-manager'));

        $this->assertFalse($procurement->hasPermissionTo('evaluasi-approval-list'));
        $this->assertFalse($procurement->hasPermissionTo('evaluasi-approve-gm'));
        $this->assertFalse($procurement->hasPermissionTo('notify-evaluasi-gm'));

        $this->assertFalse($qa->hasPermissionTo('evaluasi-approval-list'));
    }

    public function test_manager_and_gm_can_access_approval_menu_while_qa_gets_forbidden()
    {
        $vendor = $this->makeUser("PT Vendor O'Brien");
        $this->makeAnnualEvaluation($vendor, 2026, 'draft');

        $manager = $this->makeUser('Manager Pengadaan', 'Manager');
        $gm = $this->makeUser('GM Pengadaan', 'General Manager');
        $qa = $this->makeUser('QA Staff', 'Quality Assurance');

        $url = route('admin.evaluasi.approval.index', ['year' => 2026]);

        $this->flushSession();
        $this->actingAs($manager)
            ->withSession(['locale' => config('app.locale')])
            ->get($url)
            ->assertStatus(200)
            ->assertSee('Approval Evaluasi')
            ->assertSee('Verifikasi (Mgr)')
            ->assertSee('js-swal-confirm')
            ->assertSee('fas fa-exclamation text-warning')
            ->assertSee('SUP-' . $vendor->id)
            ->assertDontSee('Alert Peringatan')
            ->assertDontSee('Sahkan (GM)');

        $this->flushSession();
        $this->actingAs($gm)
            ->withSession(['locale' => config('app.locale')])
            ->get($url)
            ->assertStatus(200)
            ->assertSee('Approval Evaluasi')
            ->assertDontSee('Verifikasi (Mgr)');

        $this->flushSession();
        $this->actingAs($qa)
            ->withSession(['locale' => config('app.locale')])
            ->get($url)
            ->assertStatus(403);
    }

    public function test_monitoring_annual_tab_excludes_approval_and_alert_columns()
    {
        $vendor = $this->makeUser('PT Vendor Monitoring');
        $this->makeAnnualEvaluation($vendor, 2026, 'draft', true);

        $manager = $this->makeUser('Manager View', 'Manager');

        $response = $this->actingAs($manager)
            ->withSession(['locale' => config('app.locale')])
            ->get(route('admin.evaluasi.index', ['year' => 2026, 'tab' => 'annual']));

        $response->assertStatus(200)
            ->assertSee('Rekap & Monitoring Evaluasi Tahunan', false)
            ->assertSee('fas fa-exclamation text-warning')
            ->assertDontSee('Alert Peringatan')
            ->assertDontSee('Tindakan Alert')
            ->assertDontSee('btn-open-action-modal')
            ->assertDontSee('return confirm(')
            ->assertDontSee('Verifikasi (Mgr)')
            ->assertDontSee('Sahkan (GM)');

        $qa = $this->makeUser('QA Generate', 'Quality Assurance');
        $this->flushSession();
        $this->actingAs($qa)
            ->withSession(['locale' => config('app.locale')])
            ->get(route('admin.evaluasi.index', ['year' => 2026, 'tab' => 'annual']))
            ->assertStatus(200)
            ->assertSee('Generate Evaluasi 2026')
            ->assertSee('js-swal-confirm')
            ->assertDontSee('return confirm(');
    }

    public function test_two_tier_approval_workflow_and_status_guards()
    {
        Mail::fake();

        $vendor = $this->makeUser('PT Mitra Farmasi');
        $annual = $this->makeAnnualEvaluation($vendor, 2026, 'draft');

        $manager = $this->makeUser('Manager Satu', 'Manager');
        $gm = $this->makeUser('GM Satu', 'General Manager');
        $superAdmin = $this->makeUser('Super Admin User', 'Super Admin');
        $procurement = $this->makeUser('Procurement User', 'Procurement');

        // GM cannot approve before Manager verification
        $this->flushSession();
        $this->actingAs($gm)
            ->withSession(['locale' => config('app.locale')])
            ->post(route('admin.evaluasi.annual.approve-gm', $annual->id))
            ->assertSessionHas('error');

        $this->assertSame('draft', $annual->fresh()->status);

        // Manager verifies draft -> verified_manager
        $this->flushSession();
        $this->actingAs($manager)
            ->withSession(['locale' => config('app.locale')])
            ->post(route('admin.evaluasi.annual.verify-manager', $annual->id))
            ->assertSessionHas('success');

        $annual->refresh();
        $this->assertSame('verified_manager', $annual->status);
        $this->assertEquals($manager->id, $annual->manager_approved_by);
        Mail::assertQueued(VendorAnnualEvaluationAwaitingGmApprovalMail::class, function ($mail) use ($gm, $superAdmin, $procurement, $manager) {
            return $mail->hasTo($gm->email)
                && !$mail->hasTo($superAdmin->email)
                && !$mail->hasTo($procurement->email)
                && !$mail->hasTo($manager->email);
        });

        // Duplicate Manager verification is guarded
        $otherManager = $this->makeUser('Manager Dua', 'Manager');
        $this->flushSession();
        $this->actingAs($otherManager)
            ->withSession(['locale' => config('app.locale')])
            ->post(route('admin.evaluasi.annual.verify-manager', $annual->id))
            ->assertSessionHas('warning');
        $this->assertEquals($manager->id, $annual->fresh()->manager_approved_by);

        // GM sees Sahkan (GM) and completes final approval
        $this->flushSession();
        $this->actingAs($gm)
            ->withSession(['locale' => config('app.locale')])
            ->get(route('admin.evaluasi.approval.index', ['year' => 2026, 'status' => 'verified_manager']))
            ->assertStatus(200)
            ->assertSee('Sahkan (GM)')
            ->assertSee('js-swal-confirm');

        $this->actingAs($gm)
            ->withSession(['locale' => config('app.locale')])
            ->post(route('admin.evaluasi.annual.approve-gm', $annual->id))
            ->assertSessionHas('success');

        $annual->refresh();
        $this->assertSame('approved', $annual->status);
        $this->assertEquals($gm->id, $annual->gm_approved_by);
        Mail::assertQueued(VendorAnnualEvaluationApprovedMail::class);
    }

    public function test_user_with_only_approval_permissions_can_access_and_approve_without_evaluasi_list()
    {
        $vendor = $this->makeUser('PT Approval Only');
        $annual = $this->makeAnnualEvaluation($vendor, 2026, 'draft');

        $role = Role::firstOrCreate(['name' => 'Approval Manager Only', 'guard_name' => 'web']);
        $role->givePermissionTo(['evaluasi-approval-list', 'evaluasi-verify-manager']);

        $user = $this->makeUser('Manager Only', 'Approval Manager Only');

        $this->flushSession();
        $this->actingAs($user)
            ->withSession(['locale' => config('app.locale')])
            ->get(route('admin.evaluasi.approval.index', ['year' => 2026]))
            ->assertStatus(200)
            ->assertSee('Approval Evaluasi')
            ->assertSee('Verifikasi (Mgr)');

        $this->actingAs($user)
            ->withSession(['locale' => config('app.locale')])
            ->post(route('admin.evaluasi.annual.verify-manager', $annual->id))
            ->assertSessionHas('success');

        $this->assertSame('verified_manager', $annual->fresh()->status);
    }

    public function test_status_filter_on_approval_page_filters_rows_correctly()
    {
        $v1 = $this->makeUser('PT Alpha Draft');
        $v2 = $this->makeUser('PT Beta Approved');

        $this->makeAnnualEvaluation($v1, 2026, 'draft');
        $this->makeAnnualEvaluation($v2, 2026, 'approved');

        $manager = $this->makeUser('Manager Filter', 'Manager');

        $this->actingAs($manager)
            ->withSession(['locale' => config('app.locale')])
            ->get(route('admin.evaluasi.approval.index', ['year' => 2026, 'status' => 'draft']))
            ->assertStatus(200)
            ->assertSee('PT Alpha Draft')
            ->assertDontSee('PT Beta Approved');
    }

    public function test_manager_and_gm_emails_link_to_new_approval_menu()
    {
        $vendor = $this->makeUser('PT Email Target');
        $annual = $this->makeAnnualEvaluation($vendor, 2026, 'verified_manager');

        $mgrHtml = (new VendorAnnualEvaluationAwaitingVerificationMail(2026, 3))->render();
        $gmHtml = (new VendorAnnualEvaluationAwaitingGmApprovalMail($annual))->render();

        $expectedUrl = route('admin.evaluasi.approval.index', ['year' => 2026]);
        $this->assertStringContainsString($expectedUrl, $mgrHtml);
        $this->assertStringContainsString($expectedUrl, $gmHtml);
    }

    public function test_bulk_verify_manager_and_bulk_approve_gm()
    {
        Mail::fake();

        $v1 = $this->makeUser('PT Bulk Satu');
        $v2 = $this->makeUser('PT Bulk Dua');
        $v3 = $this->makeUser('PT Bulk Sudah Approved');

        $a1 = $this->makeAnnualEvaluation($v1, 2026, 'draft');
        $a2 = $this->makeAnnualEvaluation($v2, 2026, 'draft');
        $a3 = $this->makeAnnualEvaluation($v3, 2026, 'approved');

        $manager = $this->makeUser('Manager Bulk', 'Manager');
        $gm = $this->makeUser('GM Bulk', 'General Manager');

        $this->actingAs($manager)
            ->withSession(['locale' => config('app.locale')])
            ->get(route('admin.evaluasi.approval.index', ['year' => 2026]))
            ->assertStatus(200)
            ->assertSee('id="checkAllApproval"', false)
            ->assertSee('Verifikasi Terpilih');

        $this->actingAs($manager)
            ->withSession(['locale' => config('app.locale')])
            ->post(route('admin.evaluasi.annual.bulk-verify-manager'), [
                'ids' => [$a1->id, $a2->id, $a3->id],
            ])
            ->assertSessionHas('success');

        $this->assertSame('verified_manager', $a1->fresh()->status);
        $this->assertSame('verified_manager', $a2->fresh()->status);
        $this->assertSame('approved', $a3->fresh()->status);

        // Manager tidak boleh bulk approve GM
        $this->flushSession();
        $this->actingAs($manager)
            ->withSession(['locale' => config('app.locale')])
            ->post(route('admin.evaluasi.annual.bulk-approve-gm'), ['ids' => [$a1->id]])
            ->assertStatus(403);

        // GM melakukan bulk approve
        $this->flushSession();
        $this->actingAs($gm)
            ->withSession(['locale' => config('app.locale')])
            ->post(route('admin.evaluasi.annual.bulk-approve-gm'), [
                'ids' => [$a1->id, $a2->id],
            ])
            ->assertSessionHas('success');

        $this->assertSame('approved', $a1->fresh()->status);
        $this->assertSame('approved', $a2->fresh()->status);
        Mail::assertQueued(VendorAnnualEvaluationApprovedMail::class, 2);
    }
}
