<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Permission;

class ManagerDivisionPermissionService
{
    public const DIVISION_PROCUREMENT = 'procurement';
    public const DIVISION_QA = 'qa';

    /**
     * Mapping role + divisi SPK ke daftar direct permission user.
     *
     * @var array<string, array<string, array<int, string>>>
     */
    private const ROLE_DIVISION_PERMISSIONS = [
        'Manager' => [
            self::DIVISION_PROCUREMENT => [
                'verifikasi-verify-manager',
                'evaluasi-verify-manager',
                'notify-procurement-manager',
                'notify-evaluasi-manager',
                'notify-evaluasi-alert',
            ],
            self::DIVISION_QA => [
                'audit-verify-manager',
                'notify-qa-audit',
                'notify-qa-manager',
            ],
        ],
        'General Manager' => [
            self::DIVISION_PROCUREMENT => [
                'evaluasi-approve-gm',
                'notify-evaluasi-gm',
            ],
            self::DIVISION_QA => [],
        ],
    ];

    /**
     * Tentukan status aktif user dari field status_hapus SPK (1 = aktif, 0 = nonaktif).
     */
    public function resolveSpkActiveStatus($statusHapus, bool $default = true): bool
    {
        if ($statusHapus === null || $statusHapus === '') {
            return $default;
        }

        if (is_bool($statusHapus)) {
            return $statusHapus;
        }

        return (int) $statusHapus === 1;
    }

    /**
     * Tentukan role aplikasi berdasarkan divisi/departemen & kelompok jabatan SPK.
     */
    public function resolveSpkRole(?string $kodeDivisi, ?string $kodeDepartemen, ?string $kodeKelompokJabatan = null): ?string
    {
        $div = trim((string) $kodeDivisi);
        $dept = trim((string) $kodeDepartemen);
        $kelompok = trim((string) $kodeKelompokJabatan);

        $isProcurement = $div === 'DV00014';
        $isQa = $dept === 'DP00048' || $div === 'DV00018';

        if ($isProcurement || $isQa) {
            if ($kelompok === 'KJ00007') {
                return 'General Manager';
            }
            if ($kelompok === 'KJ00006') {
                return 'Manager';
            }
            return $isProcurement ? 'Procurement' : 'Quality Assurance';
        }

        if ($dept === 'DP00009') {
            return 'Admin IT';
        }

        return null;
    }

    /**
     * Tentukan key divisi berdasarkan kode_divisi / kode_departemen SPK.
     */
    public function resolveDivision(?string $kodeDivisi, ?string $kodeDepartemen): ?string
    {
        $div = trim((string) $kodeDivisi);
        $dept = trim((string) $kodeDepartemen);

        if ($div === 'DV00014') {
            return self::DIVISION_PROCUREMENT;
        }

        if ($dept === 'DP00048' || $div === 'DV00018') {
            return self::DIVISION_QA;
        }

        return null;
    }

    /**
     * Ambil seluruh permission approval & notifikasi untuk role Manager / General Manager (kebutuhan simulasi).
     *
     * @return array<int, string>
     */
    public function allPermissionsForRole(string $roleName): array
    {
        $byDivision = self::ROLE_DIVISION_PERMISSIONS[$roleName] ?? [];
        $all = [];
        foreach ($byDivision as $perms) {
            $all = array_merge($all, $perms);
        }

        return array_values(array_unique($all));
    }

    /**
     * Sinkronkan direct permission user berdasarkan role (Manager / General Manager) dan divisi SPK.
     */
    public function syncForUser(User $user, ?string $kodeDivisi, ?string $kodeDepartemen): void
    {
        $matchedRoles = [];
        foreach (array_keys(self::ROLE_DIVISION_PERMISSIONS) as $roleName) {
            if ($user->hasRole($roleName)) {
                $matchedRoles[] = $roleName;
            }
        }

        if (empty($matchedRoles)) {
            if ($user->permissions()->exists()) {
                $user->syncPermissions([]);
            }
            return;
        }

        $division = $this->resolveDivision($kodeDivisi, $kodeDepartemen);
        $targetNames = [];

        if ($division === null) {
            // shortcut: fallback semua permission Manager/GM untuk akun simulasi/non-Procurement-QA di branch simulasi
            foreach ($matchedRoles as $roleName) {
                $targetNames = array_merge($targetNames, $this->allPermissionsForRole($roleName));
            }
        } else {
            foreach ($matchedRoles as $roleName) {
                $rolePerms = self::ROLE_DIVISION_PERMISSIONS[$roleName][$division] ?? [];
                $targetNames = array_merge($targetNames, $rolePerms);
            }
        }

        $targetNames = array_values(array_unique($targetNames));

        if (empty($targetNames)) {
            $user->syncPermissions([]);
            return;
        }

        $existingPerms = Permission::whereIn('name', $targetNames)
            ->where('guard_name', 'web')
            ->pluck('name')
            ->all();

        $user->syncPermissions($existingPerms);
    }
}
