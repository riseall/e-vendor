<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AddEvaluasiNotificationPermissionsAndSyncRoles extends Migration
{
    private const NOTIFICATION_PERMISSIONS = [
        'notify-procurement-manager',
        'notify-evaluasi-manager',
        'notify-evaluasi-gm',
    ];

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        try {
            app()[PermissionRegistrar::class]->forgetCachedPermissions();

            foreach (self::NOTIFICATION_PERMISSIONS as $permName) {
                Permission::firstOrCreate([
                    'name' => $permName,
                    'guard_name' => 'web',
                ]);
            }

            // Rapikan role Procurement: hanya menu & notifikasi staff pengadaan (tanpa approval Manager/GM)
            $procurement = Role::where('name', 'Procurement')->first();
            if ($procurement) {
                $procurement->syncPermissions(
                    Permission::whereIn('name', [
                        'verifikasi-list',
                        'verifikasi-detail',
                        'rekualifikasi-list',
                        'rekualifikasi-initiate',
                        'evaluasi-list',
                        'evaluasi-create',
                        'supplier-list',
                        'supplier-edit-qad',
                        'supplier-detail',
                        'notify-procurement-verification',
                        'notify-evaluasi-alert',
                    ])->get()
                );
            }

            // Rapikan role Manager: menu & approval Manager + notifikasi khusus Manager
            $manager = Role::where('name', 'Manager')->first();
            if ($manager) {
                $manager->syncPermissions(
                    Permission::whereIn('name', [
                        'verifikasi-list',
                        'verifikasi-detail',
                        'verifikasi-verify-manager',
                        'evaluasi-list',
                        'evaluasi-verify-manager',
                        'evaluasi-approval-list',
                        'supplier-list',
                        'supplier-detail',
                        'rekualifikasi-list',
                        'rekualifikasi-initiate',
                        'notify-procurement-manager',
                        'notify-evaluasi-manager',
                        'notify-evaluasi-alert',
                    ])->get()
                );
            }

            // Rapikan role General Manager: menu & pengesahan GM + notifikasi khusus GM
            $gm = Role::where('name', 'General Manager')->first();
            if ($gm) {
                $gm->syncPermissions(
                    Permission::whereIn('name', [
                        'verifikasi-list',
                        'verifikasi-detail',
                        'evaluasi-list',
                        'evaluasi-approve-gm',
                        'evaluasi-approval-list',
                        'supplier-list',
                        'supplier-detail',
                        'rekualifikasi-list',
                        'notify-evaluasi-gm',
                    ])->get()
                );
            }

            // Pastikan Super Admin dan Admin IT tetap bebas dari notify-* agar inbox tidak tercampur
            $notifyPerms = Permission::where('name', 'like', 'notify-%')->get();
            foreach (['Super Admin', 'Admin IT'] as $adminRoleName) {
                $adminRole = Role::where('name', $adminRoleName)->first();
                if ($adminRole && $notifyPerms->isNotEmpty()) {
                    $adminRole->revokePermissionTo($notifyPerms);
                }
            }

            app()[PermissionRegistrar::class]->forgetCachedPermissions();
        } catch (\Exception $e) {
            // Abaikan jika tabel permission belum tersedia saat fresh migrate awal
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        try {
            app()[PermissionRegistrar::class]->forgetCachedPermissions();

            foreach (['notify-evaluasi-manager', 'notify-evaluasi-gm'] as $permName) {
                $perm = Permission::where('name', $permName)->first();
                if ($perm) {
                    $perm->delete();
                }
            }

            app()[PermissionRegistrar::class]->forgetCachedPermissions();
        } catch (\Exception $e) {
            // Ignore
        }
    }
}
