<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AddAuditManagerPermission extends Migration
{
    public function up()
    {
        try {
            app()[PermissionRegistrar::class]->forgetCachedPermissions();

            $perm = Permission::firstOrCreate([
                'name' => 'audit-verify-manager',
                'guard_name' => 'web',
            ]);

            $manager = Role::where('name', 'Manager')->first();
            if ($manager) {
                $auditList = Permission::where('name', 'audit-list')->first();
                if ($auditList) {
                    $manager->givePermissionTo($auditList);
                }
                $manager->givePermissionTo($perm);
            }

            foreach (['Super Admin', 'Admin IT'] as $roleName) {
                $role = Role::where('name', $roleName)->first();
                if ($role) {
                    $role->givePermissionTo($perm);
                }
            }
        } catch (\Exception $e) {
            // Ignore if tables not ready
        }
    }

    public function down()
    {
        try {
            app()[PermissionRegistrar::class]->forgetCachedPermissions();

            $perm = Permission::where('name', 'audit-verify-manager')->first();
            if ($perm) {
                $perm->delete();
            }
        } catch (\Exception $e) {
            // Ignore
        }
    }
}
