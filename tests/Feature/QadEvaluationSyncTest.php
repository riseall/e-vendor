<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\EvaluasiAnnualController;
use App\Models\EvaluationSetting;
use App\Models\User;
use App\Models\VendorAnnualEvaluation;
use App\Models\VendorApplication;
use App\Services\QadEvaluationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class QadEvaluationSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        URL::forceRootUrl('http://localhost');
        config([
            'services.syncmaster.api_url' => 'https://syncmaster.test',
            'services.syncmaster.key'     => 'secret-api-key',
        ]);

        $this->prepareSchema();
        $this->seedPermissions();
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

    protected function seedPermissions(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach (['evaluasi-list', 'evaluasi-create'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $role = Role::firstOrCreate(['name' => 'Quality Assurance', 'guard_name' => 'web']);
        $role->givePermissionTo(['evaluasi-list', 'evaluasi-create']);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        EvaluationSetting::getSettings();
    }

    protected function makeUser(string $name, ?string $roleName = null): User
    {
        $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $name)) . '_' . uniqid();
        $user = User::create([
            'name'     => $name,
            'username' => $slug,
            'email'    => $slug . '@example.com',
            'password' => bcrypt('secret'),
            'locale'   => 'id',
        ]);

        if ($roleName) {
            $user->assignRole($roleName);
        }

        return $user;
    }

    protected function makeApprovedVendor(string $name, ?string $qadCode = null): User
    {
        $vendor = $this->makeUser($name);
        VendorApplication::create([
            'user_id'           => $vendor->id,
            'qad_supplier_code' => $qadCode,
            'status'            => 'approved',
            'approved_at'       => now(),
        ]);

        return $vendor;
    }

    public function test_qad_service_fetches_and_scales_scores_from_syncmaster_api()
    {
        $vendor = $this->makeApprovedVendor('PT Supplier API', 'S001');

        Http::fake([
            'https://syncmaster.test/api/vendor-evaluation/S001*' => Http::response([
                'status'  => 'success',
                'message' => 'Evaluasi vendor berhasil dihitung.',
                'data'    => [
                    'po_vend'       => 'S001',
                    'vend_name'     => 'PT Supplier API',
                    'tahun'         => 2026,
                    'total_po_line' => 20,
                    'tepat_waktu'   => 18,
                    'tdk_release'   => 1,
                    'released'      => 19,
                    'po_terpenuhi'  => 17,
                    'delivery'      => 18.00,
                    'quality'       => 19.00,
                    'quantity'      => 17.00,
                ],
            ], 200),
        ]);

        $service = app(QadEvaluationService::class);
        $result = $service->fetchQadScores($vendor->id, 2026);

        $this->assertSame('S001', $result['qad_supplier_code']);
        $this->assertSame(18.0, $result['delivery_score']);
        $this->assertSame(19.0, $result['quality_score']);
        $this->assertSame(17.0, $result['quantity_score']);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://syncmaster.test/api/vendor-evaluation/S001?tahun=2026'
                && $request->hasHeader('X-API-KEY', 'secret-api-key');
        });

        // Custom weight scaling test
        $settings = EvaluationSetting::getSettings();
        $settings->update(['weight_delivery' => 30.00]);
        $scaled = $service->fetchQadScores($vendor->id, 2026, $settings->fresh());
        $this->assertSame(27.0, $scaled['delivery_score']); // (18/20)*30
    }

    public function test_qad_service_returns_zero_when_total_po_line_is_zero_and_throws_on_missing_code_or_error()
    {
        $vendorEmpty = $this->makeApprovedVendor('PT Kosong PO', 'S002');
        $vendorNoCode = $this->makeApprovedVendor('PT Tanpa Kode', null);
        $vendorFail = $this->makeApprovedVendor('PT Gagal API', 'S003');

        Http::fake([
            'https://syncmaster.test/api/vendor-evaluation/S002*' => Http::response([
                'status' => 'success',
                'data'   => ['total_po_line' => 0, 'tepat_waktu' => 0, 'released' => 0, 'po_terpenuhi' => 0],
            ], 200),
            'https://syncmaster.test/api/vendor-evaluation/S003*' => Http::response([
                'status'  => 'error',
                'message' => 'DB timeout',
            ], 500),
        ]);

        $service = app(QadEvaluationService::class);

        $emptyScores = $service->fetchQadScores($vendorEmpty->id, 2026);
        $this->assertSame(0.0, $emptyScores['delivery_score']);
        $this->assertSame(0.0, $emptyScores['quality_score']);
        $this->assertSame(0.0, $emptyScores['quantity_score']);

        try {
            $service->fetchQadScores($vendorNoCode->id, 2026);
            $this->fail('Expected RuntimeException for missing QAD code.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('QAD Supplier Code', $e->getMessage());
        }

        try {
            $service->fetchQadScores($vendorFail->id, 2026);
            $this->fail('Expected RuntimeException for API 500 response.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('SyncMaster API gagal', $e->getMessage());
        }
    }

    public function test_fetch_qad_endpoint_auto_saves_annual_evaluation_and_preserves_manual_scores()
    {
        $qa = $this->makeUser('QA Staff', 'Quality Assurance');
        $vendorWithCode = $this->makeApprovedVendor('PT Mitra Jaya', 'S100');
        $vendorNoCode = $this->makeApprovedVendor('PT Tanpa Kode', null);

        // Existing manual QA scores imported earlier
        VendorAnnualEvaluation::create([
            'vendor_id'                    => $vendorWithCode->id,
            'year'                         => 2026,
            'delivery_score_avg'           => 0,
            'quality_score_avg'            => 0,
            'quantity_score_avg'           => 0,
            'complain_score_avg'           => 15,
            'incoming_material_score_avg'  => 14,
            'safety_environment_score_avg' => 10,
            'final_score'                  => 39,
            'category'                     => 'KURANG',
            'status'                       => 'draft',
        ]);

        Http::fake([
            'https://syncmaster.test/api/vendor-evaluation/S100*' => Http::response([
                'status' => 'success',
                'data'   => [
                    'total_po_line' => 10,
                    'tepat_waktu'   => 9,
                    'released'      => 10,
                    'po_terpenuhi'  => 8,
                ],
            ], 200),
        ]);

        $this->actingAs($qa)
            ->withSession(['locale' => config('app.locale')])
            ->postJson(route('admin.evaluasi.fetch-qad'), [
                'vendor_id' => $vendorWithCode->id,
                'year'      => 2026,
            ])
            ->assertStatus(200)
            ->assertJson([
                'success' => true,
                'annual'  => [
                    'delivery_score_avg'           => 18,
                    'quality_score_avg'            => 20,
                    'quantity_score_avg'           => 16,
                    'complain_score_avg'           => 15,
                    'incoming_material_score_avg'  => 14,
                    'safety_environment_score_avg' => 10,
                    'final_score'                  => 93,
                    'category'                     => 'BAIK',
                ],
            ]);

        $this->assertDatabaseHas('vendor_annual_evaluations', [
            'vendor_id'   => $vendorWithCode->id,
            'year'        => 2026,
            'final_score' => 93.00,
            'category'    => 'BAIK',
        ]);

        // Vendor without QAD code returns informative 422
        $this->actingAs($qa)
            ->withSession(['locale' => config('app.locale')])
            ->postJson(route('admin.evaluasi.fetch-qad'), [
                'vendor_id' => $vendorNoCode->id,
                'year'      => 2026,
            ])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_pull_qad_command_skips_missing_code_and_does_not_overwrite_on_api_failure()
    {
        $vOk = $this->makeApprovedVendor('PT Sukses', 'S200');
        $vSkip = $this->makeApprovedVendor('PT Tanpa Kode', null);
        $vFail = $this->makeApprovedVendor('PT Gagal Pertahankan', 'S201');

        // Existing record for vFail should be preserved when API fails
        VendorAnnualEvaluation::create([
            'vendor_id'          => $vFail->id,
            'year'               => 2026,
            'delivery_score_avg' => 17.50,
            'quality_score_avg'  => 18.00,
            'quantity_score_avg' => 19.00,
            'final_score'        => 54.50,
            'category'           => 'KURANG',
            'status'             => 'draft',
        ]);

        Http::fake([
            'https://syncmaster.test/api/vendor-evaluation/S200*' => Http::response([
                'status' => 'success',
                'data'   => [
                    'total_po_line' => 10,
                    'tepat_waktu'   => 10,
                    'released'      => 9,
                    'po_terpenuhi'  => 10,
                ],
            ], 200),
            'https://syncmaster.test/api/vendor-evaluation/S201*' => Http::response([
                'status' => 'error',
            ], 500),
        ]);

        $this->artisan('evaluasi:pull-qad-data', ['--year' => 2026])
            ->assertExitCode(0);

        $this->assertDatabaseHas('vendor_annual_evaluations', [
            'vendor_id'          => $vOk->id,
            'year'               => 2026,
            'delivery_score_avg' => 20.00,
            'quality_score_avg'  => 18.00,
            'quantity_score_avg' => 20.00,
        ]);

        // Vendor without QAD code must be skipped completely
        $this->assertDatabaseMissing('vendor_annual_evaluations', [
            'vendor_id' => $vSkip->id,
            'year'      => 2026,
        ]);

        // Existing scores preserved on API failure
        $this->assertDatabaseHas('vendor_annual_evaluations', [
            'vendor_id'          => $vFail->id,
            'year'               => 2026,
            'delivery_score_avg' => 17.50,
        ]);
    }

    public function test_annual_index_shows_fetch_qad_buttons_without_monthly_tabs_and_import_works_by_year_only()
    {
        $qa = $this->makeUser('QA Admin', 'Quality Assurance');
        $vendor = $this->makeApprovedVendor('PT Manual & API', 'S300');

        $this->actingAs($qa)
            ->withSession(['locale' => config('app.locale')])
            ->get(route('admin.evaluasi.index', ['year' => 2026]))
            ->assertStatus(200)
            ->assertSee('Fetch QAD Massal')
            ->assertSee('Fetch QAD')
            ->assertSee('Upload Nilai Manual')
            ->assertDontSee('Progress Berjalan')
            ->assertDontSee('Bulan Evaluasi');

        $csv = "supplier_code,complain_score,incoming_material_score,safety_environment_score\nS300,14,13,9\n";
        $file = UploadedFile::fake()->createWithContent('qa_2026.csv', $csv);

        $this->actingAs($qa)
            ->withSession(['locale' => config('app.locale')])
            ->post(route('admin.evaluasi.import-qa'), [
                'year' => 2026,
                'file' => $file,
            ])
            ->assertRedirect(route('admin.evaluasi.index', ['year' => 2026]));

        $this->assertDatabaseHas('vendor_annual_evaluations', [
            'vendor_id'                    => $vendor->id,
            'year'                         => 2026,
            'complain_score_avg'           => 14.00,
            'incoming_material_score_avg'  => 13.00,
            'safety_environment_score_avg' => 9.00,
            'final_score'                  => 36.00,
        ]);

        Http::fake([
            'https://syncmaster.test/api/vendor-evaluation/S300*' => Http::response([
                'status' => 'success',
                'data'   => [
                    'total_po_line' => 20,
                    'tepat_waktu'   => 18,
                    'released'      => 20,
                    'po_terpenuhi'  => 19,
                ],
            ], 200),
        ]);

        $res = EvaluasiAnnualController::computeAnnualForYear(2026);
        $this->assertTrue($res['success']);
        $this->assertDatabaseHas('vendor_annual_evaluations', [
            'vendor_id'          => $vendor->id,
            'year'               => 2026,
            'delivery_score_avg' => 18.00,
            'quality_score_avg'  => 20.00,
            'quantity_score_avg' => 19.00,
            'complain_score_avg' => 14.00,
            'final_score'        => 93.00,
            'category'           => 'BAIK',
        ]);
    }
}
