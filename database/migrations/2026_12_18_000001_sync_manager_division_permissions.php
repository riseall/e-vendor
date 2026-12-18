<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class SyncManagerDivisionPermissions extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        try {
            app()[PermissionRegistrar::class]->forgetCachedPermissions();

            Permission::firstOrCreate([
                'name' => 'notify-qa-manager',
                'guard_name' => 'web',
            ]);

            // Hapus audit-verify-manager dari role staff QA agar hanya Manager QA yang melakukan approval level 2
            foreach (['Quality Assurance', 'Apoteker', 'Specialist'] as $qaRoleName) {
                $qaRole = Role::where('name', $qaRoleName)->first();
                if ($qaRole && $qaRole->hasPermissionTo('audit-verify-manager')) {
                    $qaRole->revokePermissionTo('audit-verify-manager');
                }
            }

            // Role Manager & General Manager hanya memegang permission umum; hak divisi diberikan via direct permission user
            $manager = Role::where('name', 'Manager')->first();
            if ($manager) {
                $manager->syncPermissions(
                    Permission::whereIn('name', [
                        'verifikasi-list',
                        'verifikasi-detail',
                        'audit-list',
                        'evaluasi-list',
                        'evaluasi-approval-list',
                        'supplier-list',
                        'supplier-detail',
                        'rekualifikasi-list',
                        'rekualifikasi-initiate',
                    ])->get()
                );
            }

            $gm = Role::where('name', 'General Manager')->first();
            if ($gm) {
                $gm->syncPermissions(
                    Permission::whereIn('name', [
                        'verifikasi-list',
                        'verifikasi-detail',
                        'evaluasi-list',
                        'evaluasi-approval-list',
                        'supplier-list',
                        'supplier-detail',
                        'rekualifikasi-list',
                    ])->get()
                );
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

            $perm = Permission::where('name', 'notify-qa-manager')->first();
            if ($perm) {
                $perm->delete();
            }

            app()[PermissionRegistrar::class]->forgetCachedPermissions();
        } catch (\Exception $e) {
            // Ignore
        }
    }
}
