<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    /**
     * Map permissions into logical module groups.
     *
     * @return array
     */
    private function getGroupedPermissions()
    {
        $permissions = Permission::all();
        $grouped = [
            'User Management' => [],
            'Master Role & Permission' => [],
            'Verifikasi Pendaftaran' => [],
            'QA Risk Assessment' => [],
            'Audit Vendor' => [],
            'Rekualifikasi Vendor' => [],
            'Master Questionnaire' => [],
            'Evaluasi Vendor' => [],
            'Supplier Terekomendasi' => [],
            'Notifikasi Email' => [],
            'Lainnya' => []
        ];

        foreach ($permissions as $permission) {
            $name = $permission->name;
            $groupName = match (true) {
                str_starts_with($name, 'user-') => 'User Management',
                str_starts_with($name, 'role-') => 'Master Role & Permission',
                str_starts_with($name, 'verifikasi-') => 'Verifikasi Pendaftaran',
                str_starts_with($name, 'qa-risk-') => 'QA Risk Assessment',
                str_starts_with($name, 'audit-') => 'Audit Vendor',
                str_starts_with($name, 'rekualifikasi-') => 'Rekualifikasi Vendor',
                str_starts_with($name, 'questionnaire-') => 'Master Questionnaire',
                str_starts_with($name, 'evaluasi-') => 'Evaluasi Vendor',
                str_starts_with($name, 'supplier-') => 'Supplier Terekomendasi',
                str_starts_with($name, 'notify-') => 'Notifikasi Email',
                default => 'Lainnya',
            };
            $grouped[$groupName][] = $permission;
        }

        return array_filter($grouped, fn($items) => !empty($items));
    }

    /**
     * Display a listing of roles.
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        $roles = Role::with('permissions')->withCount('users')->get();
        $groupedPermissions = $this->getGroupedPermissions();

        return view('admin.role.index', compact('roles', 'groupedPermissions'));
    }

    /**
     * Store a newly created role.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255|unique:roles,name',
        ]);

        $role = Role::create([
            'name' => trim($request->name),
            'guard_name' => 'web',
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Role berhasil ditambahkan.',
                'data' => $role
            ]);
        }

        return redirect()->back()->with('success', 'Role berhasil ditambahkan.');
    }

    /**
     * Get assigned permission IDs for a specific role (AJAX).
     *
     * @param  \Spatie\Permission\Models\Role  $role
     * @return \Illuminate\Http\JsonResponse
     */
    public function getPermissions(Role $role)
    {
        $assignedPermissions = $role->permissions()->pluck('name')->toArray();

        return response()->json([
            'success' => true,
            'role' => $role,
            'assigned' => $assignedPermissions
        ]);
    }

    /**
     * Update permissions assigned to a role.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Spatie\Permission\Models\Role  $role
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    public function updatePermissions(Request $request, Role $role)
    {
        $permissions = $request->input('permissions', []);
        
        // Use spatie's syncPermissions method
        $role->syncPermissions($permissions);

        // Reset permission cache immediately
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        return response()->json([
            'success' => true,
            'message' => 'Permission untuk role "' . $role->name . '" berhasil diperbarui.'
        ]);
    }

    public const SYSTEM_ROLES = ['Super Admin', 'Admin IT', 'Supplier'];

    /**
     * Remove the specified role from storage.
     *
     * @param  \Spatie\Permission\Models\Role  $role
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    public function destroy($role)
    {
        if (!($role instanceof Role)) {
            $role = Role::findOrFail($role);
        }

        $isAjax = request()->wantsJson() || request()->ajax();

        if (in_array($role->name, self::SYSTEM_ROLES, true)) {
            $msg = 'Role utama sistem "' . $role->name . '" tidak dapat dihapus.';
            if ($isAjax) {
                return response()->json([
                    'success' => false,
                    'message' => $msg
                ], 403);
            }
            return redirect()->back()->with('error', $msg);
        }

        // Cek jika role masih digunakan oleh user
        if ($role->users()->count() > 0) {
            $msg = 'Role tidak dapat dihapus karena masih digunakan oleh ' . $role->users()->count() . ' user.';
            if ($isAjax) {
                return response()->json([
                    'success' => false,
                    'message' => $msg
                ], 422);
            }
            return redirect()->back()->with('error', $msg);
        }

        $role->delete();

        // Reset permission cache
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        if ($isAjax) {
            return response()->json([
                'success' => true,
                'message' => 'Role berhasil dihapus.'
            ]);
        }

        return redirect()->back()->with('success', 'Role berhasil dihapus.');
    }
}
