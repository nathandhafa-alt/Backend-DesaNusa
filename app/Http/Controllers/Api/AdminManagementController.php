<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccessScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminManagementController extends Controller
{
    public function __construct(private readonly AccessScopeService $scopeService)
    {
    }

    public function contentSubmissions(Request $request): JsonResponse
    {
        $allowedVillageIds = $this->scopeService->getAllowedVillageIds($request->user()->id);
        $definitions = [
            'profil_desa' => ['village_profiles', 'status', ['draft'], 'village_id', 'village_name'],
            'potensi' => ['village_potentials', 'status', ['draft'], 'village_id', 'title'],
            'destinasi' => ['tourism_destinations', 'publication_status', ['draft', 'review'], 'village_id', 'name'],
            'umkm' => ['umkms', 'verification_status', ['pending', 'unverified', 'needs_revision'], 'village_id', 'name'],
            'peluang' => ['investment_opportunities', 'status', ['draft', 'review'], 'village_id', 'title'],
            'berita' => ['news', 'status', ['draft', 'review'], 'village_id', 'title'],
            'pengumuman' => ['announcements', 'status', ['draft', 'review'], 'village_id', 'title'],
            'agenda' => ['events', 'status', ['draft', 'review'], 'village_id', 'title'],
        ];
        $submissions = [];

        foreach ($definitions as $type => [$table, $statusColumn, $statuses, $villageColumn, $titleColumn]) {
            $query = DB::table($table.' as content')
                ->join('villages', 'content.'.$villageColumn, '=', 'villages.id')
                ->whereIn('content.'.$statusColumn, $statuses)
                ->whereNull('content.deleted_at')
                ->select('content.*', 'villages.name as registered_village_name');
            if ($allowedVillageIds !== null) {
                $query->whereIn('content.'.$villageColumn, $allowedVillageIds);
            }
            if ($type === 'umkm') {
                $query->where('content.status', '!=', 'archived');
            }

            foreach ($query->orderByDesc('content.id')->get() as $record) {
                $submissions[] = [
                    'id' => (string) $record->id,
                    'type' => $type,
                    'title' => (string) (
                        ($type === 'profil_desa' ? $record->village_name : $record->{$titleColumn})
                        ?? $record->address
                        ?? 'Profil desa'
                    ),
                    'village_name' => (string) $record->registered_village_name,
                    'village_id' => (int) $record->{$villageColumn},
                    'status' => (string) $record->{$statusColumn},
                    'created_at' => $record->created_at,
                    'content' => $record,
                ];
            }
        }

        usort($submissions, fn ($left, $right) => strcmp((string) $right['created_at'], (string) $left['created_at']));

        return response()->json([
            'success' => true,
            'message' => 'Daftar konten yang menunggu pemeriksaan.',
            'data' => $submissions,
        ]);
    }

    public function reviewContent(Request $request, string $type, int $id): JsonResponse
    {
        $definitions = [
            'profil_desa' => ['village_profiles', 'status', ['draft', 'published', 'archived']],
            'potensi' => ['village_potentials', 'status', ['draft', 'published', 'archived']],
            'destinasi' => ['tourism_destinations', 'publication_status', ['draft', 'review', 'published', 'archived']],
            'umkm' => ['umkms', 'verification_status', ['unverified', 'pending', 'verified', 'needs_revision', 'rejected']],
            'peluang' => ['investment_opportunities', 'status', ['draft', 'review', 'published', 'closed', 'archived']],
            'berita' => ['news', 'status', ['draft', 'review', 'published', 'archived']],
            'pengumuman' => ['announcements', 'status', ['draft', 'review', 'published', 'archived']],
            'agenda' => ['events', 'status', ['draft', 'review', 'published', 'archived']],
        ];
        if (!isset($definitions[$type])) {
            return response()->json(['success' => false, 'message' => 'Jenis konten tidak dikenal.'], 404);
        }
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'notes' => ['required_if:decision,reject', 'nullable', 'string', 'max:2000'],
        ]);
        [$table, $statusColumn, $allowedStatuses] = $definitions[$type];
        $record = DB::table($table)->where('id', $id)->whereNull('deleted_at')->first();
        if (!$record) {
            return response()->json(['success' => false, 'message' => 'Konten tidak ditemukan.'], 404);
        }
        $reviewableStatuses = $type === 'umkm'
            ? ['unverified', 'pending', 'needs_revision']
            : ['draft', 'review'];
        if (!in_array($record->{$statusColumn}, $reviewableStatuses, true)) {
            return response()->json(['success' => false, 'message' => 'Konten ini tidak lagi menunggu pemeriksaan.'], 409);
        }
        if (!$this->scopeService->canAccessVillage($request->user()->id, (int) $record->village_id)) {
            return response()->json(['success' => false, 'message' => 'Konten berada di luar cakupan wilayah Anda.'], 403);
        }

        $approved = $validated['decision'] === 'approve';
        $newStatus = match ($type) {
            'umkm' => $approved ? 'verified' : 'rejected',
            default => $approved ? 'published' : 'archived',
        };
        if (!in_array($newStatus, $allowedStatuses, true)) {
            return response()->json(['success' => false, 'message' => 'Status konten tidak didukung.'], 422);
        }
        $now = now();
        $updates = [$statusColumn => $newStatus, 'updated_at' => $now];
        if ($type === 'umkm') {
            $updates['status'] = $approved ? 'published' : 'draft';
        }
        if (in_array($type, ['berita', 'pengumuman'], true) && $approved) {
            $updates['published_at'] = $now;
        }

        DB::transaction(function () use ($table, $id, $updates, $request, $record, $validated, $type, $approved, $now) {
            DB::table($table)->where('id', $id)->update($updates);
            if ($type === 'profil_desa' && $approved) {
                if (!empty($record->village_name)) {
                    DB::table('villages')->where('id', $record->village_id)->update([
                        'name' => $record->village_name,
                        'updated_at' => $now,
                    ]);
                }
                DB::table('village_profiles')
                    ->where('village_id', $record->village_id)
                    ->where('status', 'published')
                    ->whereNull('deleted_at')
                    ->where('id', '!=', $id)
                    ->update(['status' => 'archived', 'updated_at' => $now]);
            }
            if ($type === 'umkm') {
                DB::table('umkm_verifications')->insert([
                    'umkm_id' => $id,
                    'verified_by' => $request->user()->id,
                    'status' => $updates['verification_status'],
                    'notes' => $validated['notes'] ?? null,
                    'verified_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            $this->scopeService->logAudit(
                $request->user()->id,
                $approved ? 'content.approved' : 'content.rejected',
                $table,
                $id,
                (array) $record,
                ['status' => reset($updates), 'notes' => $validated['notes'] ?? null, 'type' => $type],
                $request->ip(),
                $request->userAgent()
            );
            $this->notifyVillageContentOwner(
                (int) $record->village_id,
                (string) ($record->village_name ?? $record->title ?? $record->name ?? 'Profil desa'),
                $approved,
                $validated['notes'] ?? null,
                $type
            );
        });

        return response()->json([
            'success' => true,
            'message' => $approved ? 'Konten disetujui dan dipublikasikan.' : 'Konten ditolak dan diarsipkan.',
            'data' => DB::table($table)->find($id),
        ]);
    }

    private function notifyVillageContentOwner(int $villageId, string $title, bool $approved, ?string $notes, string $type): void
    {
        $menuKey = [
            'profil_desa' => 'profil-desa',
            'potensi' => 'potensi',
            'destinasi' => 'wisata',
            'umkm' => 'umkm',
            'peluang' => 'peluang',
            'berita' => 'berita',
            'pengumuman' => 'agenda',
            'agenda' => 'agenda',
        ][$type] ?? 'ringkasan';
        $userIds = DB::table('user_village_assignments')
            ->where('village_id', $villageId)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        if ($userIds->isEmpty()) {
            return;
        }

        $now = now();
        foreach ($userIds as $userId) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => 'content_reviewed',
                'notifiable_type' => \App\Models\User::class,
                'notifiable_id' => $userId,
                'data' => json_encode([
                    'title' => $approved ? 'Konten disetujui' : 'Konten perlu diperbaiki',
                    'message' => sprintf(
                        '%s: "%s".%s',
                        $approved ? 'Konten Anda telah disetujui' : 'Konten Anda belum disetujui',
                        $title,
                        $notes ? ' Catatan: '.$notes : ''
                    ),
                    'link' => '/dashboard/'.$menuKey,
                ]),
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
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
        $isSuperAdmin = $this->isSuperAdmin($user->id);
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
        if (!$isSuperAdmin) {
            $query->where('roles.name', $request->boolean('for_umkm') ? 'umkm_owner' : 'village_staff');
            if (!$request->boolean('for_umkm')) {
                $query->where('users.id', '!=', $user->id);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar pengguna.',
            'data' => $query->orderByDesc('users.id')->get(),
        ]);
    }

    public function umkmOwners(Request $request): JsonResponse
    {
        $allowedVillageIds = $this->scopeService->getAllowedVillageIds($request->user()->id);
        $query = DB::table('users')
            ->join('user_roles', 'users.id', '=', 'user_roles.user_id')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->join('user_village_assignments', 'users.id', '=', 'user_village_assignments.user_id')
            ->where('roles.name', 'umkm_owner')
            ->where('users.is_active', true)
            ->whereNull('users.deleted_at')
            ->select(
                'users.id',
                'users.name',
                'users.email',
                'users.is_active',
                'roles.name as role_name',
                'user_village_assignments.village_id'
            );
        if ($allowedVillageIds !== null) {
            $query->whereIn('user_village_assignments.village_id', $allowedVillageIds);
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar pemilik UMKM sesuai scope wilayah.',
            'data' => $query->distinct()->orderBy('users.name')->get(),
        ]);
    }

    public function villagesIndex(Request $request): JsonResponse
    {
        $allowedVillageIds = $this->scopeService->getAllowedVillageIds($request->user()->id);
        $profileIds = DB::table('village_profiles')
            ->select('village_id')
            ->selectRaw("COALESCE(MAX(CASE WHEN status = 'draft' THEN id END), MAX(CASE WHEN status = 'published' THEN id END)) as profile_id")
            ->whereNull('deleted_at')
            ->groupBy('village_id');

        $query = DB::table('villages')
            ->join('districts', 'villages.district_id', '=', 'districts.id')
            ->join('regencies', 'districts.regency_id', '=', 'regencies.id')
            ->join('provinces', 'regencies.province_id', '=', 'provinces.id')
            ->leftJoinSub($profileIds, 'profile_ids', function ($join) {
                $join->on('villages.id', '=', 'profile_ids.village_id');
            })
            ->leftJoin('village_profiles', 'village_profiles.id', '=', 'profile_ids.profile_id')
            ->whereNull('villages.deleted_at')
            ->select(
                'villages.id',
                'villages.district_id',
                'villages.code',
                DB::raw("COALESCE(NULLIF(village_profiles.village_name, ''), villages.name) as name"),
                'villages.is_active',
                'village_profiles.status',
                'village_profiles.village_name',
                'village_profiles.history',
                'village_profiles.vision',
                'village_profiles.mission',
                'village_profiles.area_hectares',
                'village_profiles.population_count',
                'village_profiles.hamlet_count',
                'village_profiles.address',
                'village_profiles.contact_phone',
                'village_profiles.contact_email',
                'village_profiles.latitude',
                'village_profiles.longitude',
                'districts.name as district_name',
                'regencies.id as regency_id',
                'regencies.name as regency_name',
                'provinces.id as province_id',
                'provinces.name as province_name'
            );

        if ($allowedVillageIds !== null) {
            $query->whereIn('villages.id', $allowedVillageIds);
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar desa sesuai scope akun.',
            'data' => $query->orderBy('villages.name')->get(),
        ]);
    }

    public function storeUser(Request $request): JsonResponse
    {
        $actor = $request->user();
        $isSuperAdmin = $this->isSuperAdmin($actor->id);
        $isVillageAdmin = DB::table('user_roles')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('user_roles.user_id', $actor->id)
            ->where('roles.name', 'village_admin')
            ->exists();
        if (!$isSuperAdmin && !$isVillageAdmin) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Super Admin atau Admin Desa yang dapat membuat akun staf.',
            ], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::exists('roles', 'name'), Rule::in($isSuperAdmin
                ? ['umkm_owner', 'tourist', 'investor_partner', 'village_staff', 'village_admin', 'district_admin', 'regency_admin', 'province_admin', 'super_admin']
                : ['village_staff'])],
            'scope_type' => ['required', Rule::in(['village', 'district', 'regency', 'province', 'global'])],
            'scope_id' => ['nullable', 'integer'],
            'village_id' => ['nullable', 'integer', 'exists:villages,id'],
        ]);

        $requiredScopeByRole = [
            'umkm_owner' => 'village',
            'village_staff' => 'village',
            'village_admin' => 'village',
            'district_admin' => 'district',
            'regency_admin' => 'regency',
            'province_admin' => 'province',
            'super_admin' => 'global',
        ];
        $requiredScope = $requiredScopeByRole[$validated['role']] ?? null;
        if ($requiredScope !== null && $validated['scope_type'] !== $requiredScope) {
            return response()->json(['success' => false, 'message' => 'Tipe scope tidak sesuai dengan peran akun.'], 422);
        }

        $scopeTables = [
            'village' => 'villages',
            'district' => 'districts',
            'regency' => 'regencies',
            'province' => 'provinces',
        ];
        if ($validated['scope_type'] === 'village') {
            $scopeId = $validated['village_id'] ?? $validated['scope_id'] ?? null;
            if (!$scopeId || !DB::table('villages')->where('id', $scopeId)->exists()
                || (isset($validated['scope_id'], $validated['village_id'])
                && (int) $validated['scope_id'] !== (int) $validated['village_id'])) {
                return response()->json(['success' => false, 'message' => 'Pilih desa yang menjadi scope akun.'], 422);
            }
            $validated['village_id'] = (int) $scopeId;
            $validated['scope_id'] = (int) $scopeId;
            if (!$isSuperAdmin && !$this->scopeService->canAccessVillage($actor->id, (int) $scopeId)) {
                return response()->json(['success' => false, 'message' => 'Anda hanya dapat membuat staf untuk desa dalam cakupan Anda.'], 403);
            }
        } elseif ($validated['scope_type'] !== 'global') {
            $scopeId = $validated['scope_id'] ?? null;
            if (!$scopeId || !DB::table($scopeTables[$validated['scope_type']])->where('id', $scopeId)->exists()) {
                return response()->json(['success' => false, 'message' => 'Scope wilayah tidak ditemukan.'], 422);
            }
        } else {
            $validated['scope_id'] = null;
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
        $isSuperAdmin = $this->isSuperAdmin($actor->id);
        $target = DB::table('users')->where('id', $id)->whereNull('deleted_at')->first();

        if (!$target) {
            return response()->json(['success' => false, 'message' => 'Pengguna tidak ditemukan.'], 404);
        }

        if (!$isSuperAdmin) {
            $targetRole = DB::table('user_roles')
                ->join('roles', 'user_roles.role_id', '=', 'roles.id')
                ->where('user_roles.user_id', $id)
                ->value('roles.name');
            $targetVillageIds = DB::table('user_village_assignments')
                ->where('user_id', $id)
                ->whereNotNull('village_id')
                ->pluck('village_id');

            if ($targetRole !== 'village_staff' || !$targetVillageIds->contains(fn ($villageId) => $this->scopeService->canAccessVillage($actor->id, (int) $villageId))) {
                return response()->json(['success' => false, 'message' => 'Pengguna berada di luar scope Anda.'], 403);
            }
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $willDeactivate = array_key_exists('is_active', $validated) && !$validated['is_active'];
        if ($willDeactivate && $actor->id === $id) {
            return response()->json(['success' => false, 'message' => 'Anda tidak dapat menonaktifkan akun sendiri.'], 422);
        }

        $targetIsSuperAdmin = DB::table('user_roles')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('user_roles.user_id', $id)
            ->where('roles.name', 'super_admin')
            ->exists();
        if ($willDeactivate && $targetIsSuperAdmin) {
            $activeSuperAdmins = DB::table('users')
                ->join('user_roles', 'users.id', '=', 'user_roles.user_id')
                ->join('roles', 'user_roles.role_id', '=', 'roles.id')
                ->where('roles.name', 'super_admin')
                ->where('users.is_active', true)
                ->whereNull('users.deleted_at')
                ->count();
            if ($activeSuperAdmins <= 1) {
                return response()->json(['success' => false, 'message' => 'Super Admin aktif terakhir tidak dapat dinonaktifkan.'], 422);
            }
        }

        DB::table('users')->where('id', $id)->update(array_merge($validated, ['updated_at' => now()]));
        $this->scopeService->logAudit($actor->id, 'user.updated', 'users', $id, (array) $target, $validated, $request->ip(), $request->userAgent());

        return response()->json([
            'success' => true,
            'message' => 'Pengguna berhasil diperbarui.',
            'data' => DB::table('users')->select('id', 'name', 'email', 'phone', 'is_active')->find($id),
        ]);
    }

    public function archiveUser(Request $request, int $id): JsonResponse
    {
        $actor = $request->user();
        $target = DB::table('users')->where('id', $id)->whereNull('deleted_at')->first();
        if (!$target) {
            return response()->json(['success' => false, 'message' => 'Pengguna tidak ditemukan.'], 404);
        }

        $isSuperAdmin = $this->isSuperAdmin($actor->id);
        if (!$isSuperAdmin) {
            $targetRole = DB::table('user_roles')
                ->join('roles', 'user_roles.role_id', '=', 'roles.id')
                ->where('user_roles.user_id', $id)
                ->value('roles.name');
            $targetVillageIds = DB::table('user_village_assignments')
                ->where('user_id', $id)
                ->whereNotNull('village_id')
                ->pluck('village_id');

            if ($targetRole !== 'village_staff' || !$targetVillageIds->contains(fn ($villageId) => $this->scopeService->canAccessVillage($actor->id, (int) $villageId))) {
                return response()->json(['success' => false, 'message' => 'Pengguna berada di luar scope Anda.'], 403);
            }
        }

        if ($actor->id === $id) {
            return response()->json(['success' => false, 'message' => 'Anda tidak dapat menghapus akun sendiri.'], 422);
        }

        $isActiveSuperAdmin = DB::table('users')
            ->join('user_roles', 'users.id', '=', 'user_roles.user_id')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('roles.name', 'super_admin')
            ->where('users.is_active', true)
            ->whereNull('users.deleted_at')
            ->count();
        $isTargetSuperAdmin = DB::table('user_roles')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('user_roles.user_id', $id)
            ->where('roles.name', 'super_admin')
            ->exists();
        if ($isTargetSuperAdmin && $isActiveSuperAdmin <= 1) {
            return response()->json(['success' => false, 'message' => 'Super Admin aktif terakhir tidak dapat dihapus.'], 422);
        }

        $now = now();
        DB::table('users')->where('id', $id)->update([
            'is_active' => false,
            'deleted_at' => $now,
            'updated_at' => $now,
        ]);
        $this->scopeService->logAudit($actor->id, 'user.archived', 'users', $id, (array) $target, ['is_active' => false], $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'message' => 'Akun berhasil dinonaktifkan.']);
    }

    // CRUD Master Desa (Super Admin)
    public function storeVillage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'province_id' => ['required', 'integer', 'exists:provinces,id'],
            'regency_id' => ['required', 'integer', 'exists:regencies,id'],
            'district_id' => ['required', 'integer', 'exists:districts,id'],
            'code' => ['required', 'string', 'max:25', 'unique:villages,code'],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
            'history' => ['nullable', 'string'],
            'vision' => ['nullable', 'string'],
            'mission' => ['nullable', 'string'],
            'area_hectares' => ['required', 'numeric', 'min:0'],
            'population_count' => ['required', 'integer', 'min:0'],
            'hamlet_count' => ['required', 'integer', 'min:0'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'address' => ['required', 'string', 'max:2000'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'contact_email' => ['nullable', 'email', 'max:255'],
        ]);

        $regionMatches = DB::table('districts')
            ->join('regencies', 'districts.regency_id', '=', 'regencies.id')
            ->where('districts.id', $validated['district_id'])
            ->where('regencies.id', $validated['regency_id'])
            ->where('regencies.province_id', $validated['province_id'])
            ->exists();
        if (!$regionMatches) {
            return response()->json([
                'success' => false,
                'message' => 'Kecamatan harus berada di kabupaten/kota dan provinsi yang dipilih.',
                'errors' => ['district_id' => ['Kombinasi wilayah tidak sesuai.']],
            ], 422);
        }

        $now = now();
        $id = DB::transaction(function () use ($validated, $now) {
            $villageId = DB::table('villages')->insertGetId([
                'district_id' => $validated['district_id'],
                'code' => $validated['code'],
                'name' => $validated['name'],
                'is_active' => $validated['is_active'] ?? true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('village_profiles')->insert([
                'village_id' => $villageId,
                'village_name' => $validated['name'],
                'history' => $validated['history'] ?? null,
                'vision' => $validated['vision'] ?? null,
                'mission' => $validated['mission'] ?? null,
                'area_hectares' => $validated['area_hectares'],
                'population_count' => $validated['population_count'],
                'hamlet_count' => $validated['hamlet_count'],
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'address' => $validated['address'],
                'contact_phone' => $validated['contact_phone'] ?? null,
                'contact_email' => $validated['contact_email'] ?? null,
                'status' => 'published',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $villageId;
        });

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
            'province_id' => ['sometimes', 'required', 'integer', 'exists:provinces,id'],
            'regency_id' => ['sometimes', 'required', 'integer', 'exists:regencies,id'],
            'district_id' => ['sometimes', 'required', 'integer', 'exists:districts,id'],
            'is_active' => ['sometimes', 'boolean'],
            'history' => ['sometimes', 'nullable', 'string'],
            'vision' => ['sometimes', 'nullable', 'string'],
            'mission' => ['sometimes', 'nullable', 'string'],
            'area_hectares' => ['sometimes', 'required', 'numeric', 'min:0'],
            'population_count' => ['sometimes', 'required', 'integer', 'min:0'],
            'hamlet_count' => ['sometimes', 'required', 'integer', 'min:0'],
            'latitude' => ['nullable', 'required_with:longitude,address', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude,address', 'numeric', 'between:-180,180'],
            'address' => ['sometimes', 'required', 'string', 'max:2000'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'contact_email' => ['sometimes', 'nullable', 'email', 'max:255'],
        ]);

        $districtId = (int) ($validated['district_id'] ?? $existing->district_id);
        $districtQuery = DB::table('districts')
            ->join('regencies', 'districts.regency_id', '=', 'regencies.id')
            ->where('districts.id', $districtId);
        if (isset($validated['regency_id'])) {
            $districtQuery->where('regencies.id', $validated['regency_id']);
        }
        if (isset($validated['province_id'])) {
            $districtQuery->where('regencies.province_id', $validated['province_id']);
        }
        if (!$districtQuery->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Kecamatan harus berada di kabupaten/kota dan provinsi yang dipilih.',
                'errors' => ['district_id' => ['Kombinasi wilayah tidak sesuai.']],
            ], 422);
        }

        $villageFields = array_intersect_key($validated, array_flip(['name', 'is_active', 'district_id']));
        $profileFields = array_diff_key($validated, array_flip(['name', 'is_active', 'district_id', 'province_id', 'regency_id']));
        if (isset($validated['name'])) {
            $profileFields['village_name'] = $validated['name'];
        }
        DB::transaction(function () use ($id, $villageFields, $profileFields) {
            if ($villageFields) {
                DB::table('villages')->where('id', $id)->update(array_merge($villageFields, ['updated_at' => now()]));
            }
            if ($profileFields) {
                $profile = DB::table('village_profiles')
                    ->where('village_id', $id)
                    ->where('status', 'published')
                    ->whereNull('deleted_at')
                    ->latest('id')
                    ->first();
                DB::table('village_profiles')
                    ->where('village_id', $id)
                    ->where('status', 'draft')
                    ->whereNull('deleted_at')
                    ->update(['status' => 'archived', 'updated_at' => now()]);
                if ($profile) {
                    DB::table('village_profiles')->where('id', $profile->id)->update(array_merge($profileFields, ['updated_at' => now()]));
                } else {
                    DB::table('village_profiles')->insert(array_merge($profileFields, [
                        'village_id' => $id,
                        'status' => 'published',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]));
                }
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Data desa diperbarui.',
            'data' => DB::table('villages')->find($id),
        ]);
    }

    public function archiveVillage(int $id): JsonResponse
    {
        $village = DB::table('villages')->where('id', $id)->whereNull('deleted_at')->first();
        if (!$village) {
            return response()->json(['success' => false, 'message' => 'Desa tidak ditemukan.'], 404);
        }

        $now = now();
        DB::table('villages')->where('id', $id)->update([
            'is_active' => false,
            'deleted_at' => $now,
            'updated_at' => $now,
        ]);

        return response()->json(['success' => true, 'message' => 'Desa berhasil diarsipkan.']);
    }

    private function isSuperAdmin(int $userId): bool
    {
        return DB::table('user_roles')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('user_roles.user_id', $userId)
            ->where('roles.name', 'super_admin')
            ->exists();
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