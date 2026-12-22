<?php

namespace Tests\Feature;

use App\Mail\VendorAuditAwaitingManagerApprovalMail;
use App\Models\User;
use App\Models\VendorApplication;
use App\Models\VendorAudit;
use App\Services\ManagerDivisionPermissionService;
use App\Services\VendorApplicationNotificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ManagerDivisionPermissionSyncTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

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
                $table->string('application_number')->nullable();
                $table->string('status')->default('draft');
                $table->timestamps();
                $table->softDeletes();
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

        if (!Schema::hasTable('vendor_audits')) {
            Schema::create('vendor_audits', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('vendor_application_id');
                $table->string('audit_type', 20)->default('on_desk');
                $table->string('status', 40)->default('pending_manager');
                $table->timestamps();
            });
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $allPerms = [
            'verifikasi-list',
            'verifikasi-verify-manager',
            'audit-list',
            'audit-verify-manager',
            'evaluasi-list',
            'evaluasi-verify-manager',
            'evaluasi-approve-gm',
            'notify-procurement-manager',
            'notify-qa-audit',
            'notify-qa-manager',
            'notify-evaluasi-manager',
            'notify-evaluasi-gm',
            'notify-evaluasi-alert',
        ];

        foreach ($allPerms as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $managerRole = Role::firstOrCreate(['name' => 'Manager', 'guard_name' => 'web']);
        $managerRole->syncPermissions(['verifikasi-list', 'audit-list', 'evaluasi-list']);

        $gmRole = Role::firstOrCreate(['name' => 'General Manager', 'guard_name' => 'web']);
        $gmRole->syncPermissions(['verifikasi-list', 'evaluasi-list']);

        Role::firstOrCreate(['name' => 'Procurement', 'guard_name' => 'web']);
    }

    public function test_manager_and_gm_permissions_are_synced_by_division_and_qa_audit_mail_targets_qa_manager_only(): void
    {
        $service = app(ManagerDivisionPermissionService::class);

        $procManager = User::create([
            'name'      => 'Manager Pengadaan',
            'username'  => 'MGR001',
            'email'     => 'mgr.proc@example.com',
            'password'  => bcrypt('secret123'),
            'is_active' => true,
        ]);
        $procManager->assignRole('Manager');
        $service->syncForUser($procManager, 'DV00014', null);

        $qaManager = User::create([
            'name'      => 'Manager QA',
            'username'  => 'MGR002',
            'email'     => 'mgr.qa@example.com',
            'password'  => bcrypt('secret123'),
            'is_active' => true,
        ]);
        $qaManager->assignRole('Manager');
        $service->syncForUser($qaManager, 'DV00018', 'DP00048');

        $procGm = User::create([
            'name'      => 'GM Pengadaan',
            'username'  => 'GM001',
            'email'     => 'gm.proc@example.com',
            'password'  => bcrypt('secret123'),
            'is_active' => true,
        ]);
        $procGm->assignRole('General Manager');
        $service->syncForUser($procGm, 'DV00014', null);

        $qaGm = User::create([
            'name'      => 'GM QA',
            'username'  => 'GM002',
            'email'     => 'gm.qa@example.com',
            'password'  => bcrypt('secret123'),
            'is_active' => true,
        ]);
        $qaGm->assignRole('General Manager');
        $service->syncForUser($qaGm, 'DV00018', 'DP00048');

        $procManager->refresh();
        $qaManager->refresh();
        $procGm->refresh();
        $qaGm->refresh();

        $this->assertTrue($procManager->hasPermissionTo('evaluasi-verify-manager'));
        $this->assertTrue($procManager->hasPermissionTo('notify-evaluasi-manager'));
        $this->assertFalse($procManager->hasPermissionTo('audit-verify-manager'));
        $this->assertFalse($procManager->hasPermissionTo('notify-qa-manager'));

        $this->assertTrue($qaManager->hasPermissionTo('audit-verify-manager'));
        $this->assertTrue($qaManager->hasPermissionTo('notify-qa-manager'));
        $this->assertFalse($qaManager->hasPermissionTo('evaluasi-verify-manager'));
        $this->assertFalse($qaManager->hasPermissionTo('notify-evaluasi-manager'));

        $this->assertTrue($procGm->hasPermissionTo('evaluasi-approve-gm'));
        $this->assertTrue($procGm->hasPermissionTo('notify-evaluasi-gm'));
        $this->assertFalse($qaGm->hasPermissionTo('evaluasi-approve-gm'));
        $this->assertFalse($qaGm->hasPermissionTo('notify-evaluasi-gm'));

        // Uji pengiriman email audit pending_manager hanya ke Manager QA
        Mail::fake();
        $vendor = User::create([
            'name'      => 'PT Vendor Test',
            'username'  => 'VND001',
            'email'     => 'vendor@example.com',
            'password'  => bcrypt('secret123'),
            'is_active' => true,
        ]);
        $app = VendorApplication::create([
            'user_id'            => $vendor->id,
            'application_number' => 'REG-TEST-001',
            'status'             => 'audit_pending',
        ]);
        $audit = VendorAudit::create([
            'vendor_application_id' => $app->id,
            'audit_type'            => VendorAudit::TYPE_ON_DESK,
            'status'                => VendorAudit::STATUS_PENDING_MANAGER,
        ]);

        app(VendorApplicationNotificationService::class)->auditAwaitingManagerApproval($audit);

        Mail::assertQueued(VendorAuditAwaitingManagerApprovalMail::class, function ($mail) use ($qaManager, $procManager) {
            return $mail->hasTo($qaManager->email) && !$mail->hasTo($procManager->email);
        });

        // Uji perpindahan divisi: Manager Pengadaan pindah ke QA
        $service->syncForUser($procManager, 'DV00018', 'DP00048');
        $procManager->refresh();
        $this->assertTrue($procManager->hasPermissionTo('audit-verify-manager'));
        $this->assertFalse($procManager->hasPermissionTo('evaluasi-verify-manager'));

        // Uji demote role: bukan Manager lagi -> direct permission dibersihkan
        $procManager->syncRoles(['Procurement']);
        $service->syncForUser($procManager, 'DV00018', 'DP00048');
        $procManager->refresh();
        $this->assertFalse($procManager->hasPermissionTo('audit-verify-manager'));
    }

    public function test_resolve_spk_role_maps_kode_kelompok_jabatan_for_manager_and_gm(): void
    {
        $service = app(ManagerDivisionPermissionService::class);

        $this->assertSame('Manager', $service->resolveSpkRole('DV00014', null, 'KJ00006'));
        $this->assertSame('General Manager', $service->resolveSpkRole('DV00014', null, 'KJ00007'));
        $this->assertSame('Procurement', $service->resolveSpkRole('DV00014', null, 'KJ00001'));

        $this->assertSame('Manager', $service->resolveSpkRole('DV00018', 'DP00048', 'KJ00006'));
        $this->assertSame('General Manager', $service->resolveSpkRole(null, 'DP00048', 'KJ00007'));
        $this->assertSame('Quality Assurance', $service->resolveSpkRole('DV00018', 'DP00048', null));

        $this->assertSame('Admin IT', $service->resolveSpkRole(null, 'DP00009', 'KJ00006'));
        $this->assertNull($service->resolveSpkRole('DV99999', 'DP99999', 'KJ00006'));

        $this->assertTrue($service->resolveSpkActiveStatus(1));
        $this->assertTrue($service->resolveSpkActiveStatus('1'));
        $this->assertTrue($service->resolveSpkActiveStatus(true));
        $this->assertFalse($service->resolveSpkActiveStatus(0));
        $this->assertFalse($service->resolveSpkActiveStatus('0'));
        $this->assertFalse($service->resolveSpkActiveStatus(false));
        $this->assertTrue($service->resolveSpkActiveStatus(null));
    }

    public function test_simulation_account_gets_approval_permissions_for_manager_and_gm(): void
    {
        $service = app(ManagerDivisionPermissionService::class);

        $simUser = User::create([
            'name'      => 'Akun Simulasi',
            'username'  => 'SIM001',
            'email'     => 'sim@example.com',
            'password'  => bcrypt('secret123'),
            'is_active' => true,
        ]);

        // 1. Ganti role di Manajemen User (tanpa divisi Procurement/QA)
        $simUser->syncRoles(['Manager']);
        $service->syncForUser($simUser, null, 'DP00009');
        $simUser->refresh();
        $this->assertTrue($simUser->hasPermissionTo('verifikasi-verify-manager'));
        $this->assertTrue($simUser->hasPermissionTo('evaluasi-verify-manager'));
        $this->assertTrue($simUser->hasPermissionTo('audit-verify-manager'));

        // 2. Ganti via session simulated_role ke General Manager
        $simUser->syncRoles(['Procurement']);
        $service->syncForUser($simUser, null, null);
        session(['simulated_role' => 'General Manager']);
        $this->assertTrue($simUser->hasPermissionTo('evaluasi-approve-gm'));
        $this->assertFalse($simUser->hasPermissionTo('audit-verify-manager'));
        session()->forget('simulated_role');
    }
}
