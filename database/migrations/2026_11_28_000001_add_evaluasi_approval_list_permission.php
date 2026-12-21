<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AddEvaluasiApprovalListPermission extends Migration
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

            $perm = Permission::firstOrCreate([
                'name' => 'evaluasi-approval-list',
                'guard_name' => 'web',
            ]);

            foreach (['Super Admin', 'Admin IT'] as $roleName) {
                $role = Role::where('name', $roleName)->first();
                if ($role && !$role->hasPermissionTo($perm)) {
                    $role->givePermissionTo($perm);
                }
            }

            $approverRoles = Role::whereHas('permissions', function ($query) {
                $query->whereIn('name', ['evaluasi-verify-manager', 'evaluasi-approve-gm']);
            })->get();

            foreach ($approverRoles as $role) {
                if (!$role->hasPermissionTo($perm)) {
                    $role->givePermissionTo($perm);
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

            $perm = Permission::where('name', 'evaluasi-approval-list')->first();
            if ($perm) {
                $perm->delete();
            }

            app()[PermissionRegistrar::class]->forgetCachedPermissions();
        } catch (\Exception $e) {
            // Abaikan error rollback jika tabel tidak tersedia
        }
    }
}
