<?php

namespace App\Http\Controllers;

use App\Models\mst_anggota;
use App\Models\User;
use App\Services\ManagerDivisionPermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index()
    {
        $users = User::all();
        $roles = Role::all();
        return view('admin.user.index', compact('users', 'roles'));
    }

    public function getUser(Request $request)
    {
        $query = User::with(['roles' => function ($q) {
            $q->select('name');
        }]);

        $users = $query->select(['id', 'name', 'username', 'email', 'locale', 'is_active'])->get();

        return response()->json([
            'data' => $users
        ]);
    }

    public function searchInternalUser(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        if (strlen($q) < 2) {
            return response()->json([
                'results' => []
            ]);
        }

        $apiBase = rtrim((string) config('services.syncmaster.api_url'), '/');
        $apiKey  = config('services.syncmaster.key');
        if ($apiBase === '' || empty($apiKey)) {
            return response()->json(['results' => []]);
        }

        try {
            $res = Http::timeout(5)->withOptions([
                'verify' => config('services.syncmaster.verify', true),
            ])->withHeaders([
                'X-API-KEY' => $apiKey,
                'Accept'    => 'application/json',
            ])->get($apiBase . '/api/mst-anggota/' . urlencode($q));

            if (!$res->successful()) {
                return response()->json(['results' => []]);
            }

            $raw = $res->json('data') ?? $res->json();
            if (empty($raw) || !is_array($raw)) {
                return response()->json(['results' => []]);
            }

            // Handle both single object (GET /api/mst-anggota/{nik}) and list
            $items = isset($raw['nik'])
                ? [(object) $raw]
                : collect($raw)
                    ->filter(fn($row) => is_array($row) && !empty($row['nik']))
                    ->map(fn($row) => (object) $row);

            // ponytail: auto-map role matching FortifyServiceProvider
            $divisionService = app(ManagerDivisionPermissionService::class);
            $results = collect($items)
                ->filter(function ($item) use ($divisionService) {
                    return $divisionService->resolveSpkActiveStatus($item->status_hapus ?? null, true);
                })
                ->map(function ($item) use ($divisionService) {
                $kode_divisi = isset($item->kode_divisi) ? trim($item->kode_divisi) : '';
                $kode_departemen = isset($item->kode_departemen) ? trim($item->kode_departemen) : '';
                $kode_kelompok_jabatan = isset($item->kode_kelompok_jabatan) ? trim($item->kode_kelompok_jabatan) : '';

                $suggestedRole = $divisionService->resolveSpkRole(
                    $kode_divisi,
                    $kode_departemen,
                    $kode_kelompok_jabatan
                ) ?? '';

                $displayText = $item->nama . ' (' . $item->nik . ')';
                if (!empty($item->ref_nama_jabatan)) {
                    $displayText .= ' - ' . $item->ref_nama_jabatan;
                }

                $email = !empty($item->email) ? $item->email : ($item->nik . '@perusahaan.id');

                return [
                    'id' => $item->nik,
                    'text' => $displayText,
                    'nik' => $item->nik,
                    'nama' => $item->nama,
                    'email' => $email,
                    'suggested_role' => $suggestedRole,
                    'status_hapus' => $divisionService->resolveSpkActiveStatus($item->status_hapus ?? null, true) ? 1 : 0,
                    'jabatan' => isset($item->ref_nama_jabatan) ? $item->ref_nama_jabatan : '',
                    'departemen' => isset($item->ref_nama_departemen) ? $item->ref_nama_departemen : '',
                    'divisi' => isset($item->ref_nama_divisi) ? $item->ref_nama_divisi : ''
                ];
            })->values();

            return response()->json([
                'results' => $results
            ]);
        } catch (\Throwable $e) {
            Log::warning('SyncMaster searchInternalUser failed: ' . $e->getMessage());
            return response()->json([
                'results' => []
            ]);
        }
    }

    public function store(Request $request)
    {
        $userType = $request->input('user_type', 'internal');

        if ($userType === 'internal') {
            $request->validate([
                'name' => 'required|string|max:255',
                'username' => 'required|string|unique:users,username',
                'email' => 'required|email|unique:users,email',
                'role' => 'nullable|string',
                'locale' => 'nullable|in:id,en,zh',
            ]);

            // ponytail: Auth karyawan internal dicek langsung ke db_master.mst_anggota di FortifyServiceProvider.
            // Password lokal diisi token acak yang aman.
            $password = Str::random(24);
            $role = $request->input('role');
        } else {
            $request->validate([
                'name' => 'required|string|max:255',
                'username' => 'required|string|unique:users,username',
                'email' => 'required|email|unique:users,email',
                'password' => 'required|string|min:6',
                'locale' => 'nullable|in:id,en,zh',
            ]);

            $password = $request->input('password');
            $role = 'Supplier';
        }

        $user = User::create([
            'name' => $request->name,
            'username' => $request->username,
            'email' => $request->email,
            'locale' => $request->input('locale', 'id'),
            'password' => Hash::make($password),
            'is_active' => 1,
        ]);

        if ($role) {
            $user->syncRoles([$role]);
        }
        $this->syncManagerDivisionPermissions($user);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => ($userType === 'internal' ? 'Karyawan internal' : 'Supplier') . ' berhasil ditambahkan.',
                'data' => $user
            ]);
        }

        return redirect()->back()->with('success', 'User berhasil ditambahkan.');
    }

    public function update(Request $request, User $user)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'username' => 'required|string|unique:users,username,' . $user->id,
            'email' => 'required|email|unique:users,email,' . $user->id,
            'role' => 'nullable|string',
            'locale' => 'nullable|in:id,en,zh',
            'is_active' => 'nullable|boolean',
        ]);

        $userData = [
            'name' => $request->name,
            'username' => $request->username,
            'email' => $request->email,
            'locale' => $request->input('locale', $user->locale ?: 'id'),
            'is_active' => $request->boolean('is_active'),
        ];

        if ($request->filled('password')) {
            $userData['password'] = bcrypt($request->password);
        }

        $user->update($userData);

        if ($request->has('role')) {
            $user->syncRoles($request->role ? [$request->role] : []);
        }
        $this->syncManagerDivisionPermissions($user);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'User berhasil diperbarui.',
                'data' => $user
            ]);
        }

        return redirect()->back()->with('success', 'User berhasil diperbarui.');
    }

    public function destroy(User $user)
    {
        if (auth()->id() === $user->id) {
            if (request()->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Anda tidak dapat menghapus akun Anda sendiri yang sedang aktif digunakan.'
                ], 422);
            }
            return redirect()->back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri yang sedang aktif digunakan.');
        }

        try {
            $user->syncRoles([]);
            $user->delete();

            if (request()->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'User berhasil dihapus.'
                ]);
            }

            return redirect()->back()->with('success', 'User berhasil dihapus.');
        } catch (\Throwable $e) {
            if (request()->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Gagal menghapus user: ' . $e->getMessage()
                ], 500);
            }

            return redirect()->back()->with('error', 'Gagal menghapus user: ' . $e->getMessage());
        }
    }

    /**
     * Sinkronkan direct permission divisi untuk user Manager / General Manager dari SyncMaster.
     */
    private function syncManagerDivisionPermissions(User $user): void
    {
        $service = app(ManagerDivisionPermissionService::class);
        if (!$user->hasAnyRole(['Manager', 'General Manager'])) {
            $service->syncForUser($user, null, null);
            return;
        }

        $apiBase = rtrim((string) config('services.syncmaster.api_url'), '/');
        $apiKey = config('services.syncmaster.key');
        if ($apiBase === '' || empty($apiKey) || empty($user->username)) {
            $service->syncForUser($user, null, null);
            return;
        }

        try {
            $res = Http::timeout(5)->withOptions([
                'verify' => config('services.syncmaster.verify', true),
            ])->withHeaders([
                'X-API-KEY' => $apiKey,
                'Accept'    => 'application/json',
            ])->get($apiBase . '/api/mst-anggota/' . urlencode($user->username));

            if (!$res->successful()) {
                $service->syncForUser($user, null, null);
                return;
            }

            $raw = $res->json('data') ?? $res->json();
            if (empty($raw) || !is_array($raw)) {
                $service->syncForUser($user, null, null);
                return;
            }

            $member = isset($raw['nik']) ? $raw : collect($raw)->firstWhere('nik', $user->username);
            if (!is_array($member)) {
                $service->syncForUser($user, null, null);
                return;
            }

            $service->syncForUser(
                $user,
                $member['kode_divisi'] ?? null,
                $member['kode_departemen'] ?? null
            );
        } catch (\Throwable $e) {
            Log::warning('SyncMaster division lookup failed for user permission sync: ' . $e->getMessage());
            $service->syncForUser($user, null, null);
        }
    }
}
