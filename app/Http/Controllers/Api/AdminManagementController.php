<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccessScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AdminManagementController extends Controller
{
    public function __construct(private readonly AccessScopeService $scopeService)
    {
    }

    public function dashboardAnalytics(Request $request): JsonResponse
    {
        $user = $request->user();
        $allowedVillageIds = $this->scopeService->getAllowedVillageIds($user->id);

        $applyScope = function ($query, string $column = 'village_id') use ($allowedVillageIds) {
            if ($allowedVillageIds !== null) {
                $query->whereIn($column, $allowedVillageIds);
            }
            return $query;
        };

        $villagesCount = $applyScope(DB::table('villages')->whereNull('deleted_at'), 'id')->count();
        $potentialsCount = $applyScope(DB::table('village_potentials')->whereNull('deleted_at'))->count();
        $tourismCount = $applyScope(DB::table('tourism_destinations')->whereNull('deleted_at'))->count();
        $umkmTotal = $applyScope(DB::table('umkms')->whereNull('deleted_at'))->count();
        $umkmVerified = $applyScope(DB::table('umkms')->whereNull('deleted_at')->where('verification_status', 'verified'))->count();
        $opportunitiesCount = $applyScope(DB::table('investment_opportunities')->whereNull('deleted_at'))->count();
        $complaintsOpen = $applyScope(DB::table('complaints')->whereNull('deleted_at')->whereNotIn('status', ['resolved', 'rejected']))->count();
        $newsCount = $applyScope(DB::table('news')->whereNull('deleted_at'))->count();

        return response()->json([
            'success' => true,
            'message' => 'Ringkasan analitik sesuai scope wilayah.',
            'data' => [
                'villages_count' => $villagesCount,
                'potentials_count' => $potentialsCount,
                'tourism_count' => $tourismCount,
                'umkm_total' => $umkmTotal,
                'umkm_verified' => $umkmVerified,
                'investment_opportunities_count' => $opportunitiesCount,
                'open_complaints_count' => $complaintsOpen,
                'news_count' => $newsCount,
                'scope_village_ids' => $allowedVillageIds,
            ],
        ]);
    }

    // CRUD Pengguna & Staf (Super Admin untuk semua role; Admin Desa untuk village_staff di desanya)
    public function usersIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        $allowedVillageIds = $this->scopeService->getAllowedVillageIds($user->id);

        $query = DB::table('users')
            ->leftJoin('user_roles', 'users.id', '=', 'user_roles.user_id')
            ->leftJoin('roles', 'user_roles.role_id', '=', 'roles.id')
            ->leftJoin('user_village_assignments', 'users.id', '=', 'user_village_assignments.user_id')
            ->whereNull('users.deleted_at')
            ->select(
                'users.id',
                'users.name',
                'users.email',
                'users.phone',
                'users.is_active',
                'roles.name as role_name',
                'roles.label as role_label',
                'user_village_assignments.village_id',
                'user_village_assignments.scope_type',
                'user_village_assignments.scope_id'
            );

        if ($allowedVillageIds !== null) {
            $query->whereIn('user_village_assignments.village_id', $allowedVillageIds);
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar pengguna.',
            'data' => $query->orderByDesc('users.id')->get(),
        ]);
    }

    public function storeUser(Request $request): JsonResponse
    {
        $actor = $request->user();
        $isSuperAdmin = DB::table('user_roles')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('user_roles.user_id', $actor->id)
            ->where('roles.name', 'super_admin')
            ->exists();

        // Admin Desa hanya boleh membuat akun village_staff di desanya; Super Admin boleh semua role aktif
        $allowedRoles = $isSuperAdmin
            ? ['umkm_owner', 'tourist', 'investor_partner', 'village_staff', 'village_admin', 'district_admin', 'regency_admin', 'province_admin', 'super_admin']
            : ['village_staff'];

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::in($allowedRoles)],
            'scope_type' => ['required', Rule::in(['village', 'district', 'regency', 'province', 'global'])],
            'scope_id' => ['nullable', 'integer'],
            'village_id' => ['nullable', 'integer', 'exists:villages,id'],
        ]);

        if (!$isSuperAdmin) {
            if (empty($validated['village_id']) || !$this->scopeService->canAccessVillage($actor->id, (int) $validated['village_id'])) {
                return response()->json(['success' => false, 'message' => 'Desa penugasan di luar scope Anda.'], 403);
            }
        }

        $now = now();
        $userId = DB::transaction(function () use ($validated, $now) {
            $id = DB::table('users')->insertGetId([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'phone' => $validated['phone'] ?? null,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $roleId = DB::table('roles')->where('name', $validated['role'])->value('id');
            DB::table('user_roles')->insert([
                'user_id' => $id,
                'role_id' => $roleId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('user_village_assignments')->insert([
                'user_id' => $id,
                'village_id' => $validated['village_id'] ?? null,
                'scope_type' => $validated['scope_type'],
                'scope_id' => $validated['scope_id'] ?? ($validated['village_id'] ?? null),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $id;
        });

        $this->scopeService->logAudit($actor->id, 'user.created', 'users', $userId, null, ['email' => $validated['email'], 'role' => $validated['role']], $request->ip(), $request->userAgent());

        return response()->json([
            'success' => true,
            'message' => 'Pengguna berhasil dibuat.',
            'data' => DB::table('users')->select('id', 'name', 'email', 'phone', 'is_active')->find($userId),
        ], 201);
    }

    public function updateUser(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        $target = DB::table('users')->where('id', $id)->whereNull('deleted_at')->first();

        if (!$target) {
            return response()->json(['success' => false, 'message' => 'Pengguna tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        DB::table('users')->where('id', $id)->update(array_merge($validated, ['updated_at' => now()]));
        $this->scopeService->logAudit($actor->id, 'user.updated', 'users', $id, (array) $target, $validated, $request->ip(), $request->userAgent());

        return response()->json([
            'success' => true,
            'message' => 'Pengguna berhasil diperbarui.',
            'data' => DB::table('users')->select('id', 'name', 'email', 'phone', 'is_active')->find($id),
        ]);
    }

    // CRUD Master Desa (Super Admin)
    public function storeVillage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'district_id' => ['required', 'integer', 'exists:districts,id'],
            'code' => ['required', 'string', 'max:25', 'unique:villages,code'],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $now = now();
        $id = DB::table('villages')->insertGetId([
            'district_id' => $validated['district_id'],
            'code' => $validated['code'],
            'name' => $validated['name'],
            'is_active' => $validated['is_active'] ?? true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Desa berhasil ditambahkan.',
            'data' => DB::table('villages')->find($id),
        ], 201);
    }

    public function updateVillage(Request $request, int $id): JsonResponse
    {
        $existing = DB::table('villages')->where('id', $id)->whereNull('deleted_at')->first();
        if (!$existing) {
            return response()->json(['success' => false, 'message' => 'Desa tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        DB::table('villages')->where('id', $id)->update(array_merge($validated, ['updated_at' => now()]));

        return response()->json([
            'success' => true,
            'message' => 'Data desa diperbarui.',
            'data' => DB::table('villages')->find($id),
        ]);
    }

    public function auditLogs(): JsonResponse
    {
        $logs = DB::table('audit_logs')
            ->leftJoin('users', 'audit_logs.user_id', '=', 'users.id')
            ->select('audit_logs.*', 'users.name as user_name', 'users.email as user_email')
            ->orderByDesc('audit_logs.id')
            ->limit(100)
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar audit log terbaru.',
            'data' => $logs,
        ]);
    }
}