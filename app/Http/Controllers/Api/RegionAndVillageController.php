<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccessScopeService;
use App\Services\ImageStorage;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RegionAndVillageController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly ImageStorage $imageStorage,
        private readonly NotificationService $notificationService
    ) {
    }

    public function provinces(): JsonResponse
    {
        $data = DB::table('provinces')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar provinsi.',
            'data' => $data,
        ]);
    }

    public function regencies(Request $request): JsonResponse
    {
        $query = DB::table('regencies')->orderBy('name');

        if ($request->filled('province_id')) {
            $query->where('province_id', (int) $request->query('province_id'));
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar kabupaten/kota.',
            'data' => $query->get(),
        ]);
    }

    public function districts(Request $request): JsonResponse
    {
        $query = DB::table('districts')->orderBy('name');

        if ($request->filled('regency_id')) {
            $query->where('regency_id', (int) $request->query('regency_id'));
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar kecamatan.',
            'data' => $query->get(),
        ]);
    }

    public function villageCatalog(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'district_id' => ['required', 'integer', 'exists:districts,id'],
        ]);
        $villageAdminRoleId = DB::table('roles')->where('name', 'village_admin')->value('id');
        $connectedVillageIds = DB::table('user_village_assignments')
            ->join('users', 'users.id', '=', 'user_village_assignments.user_id')
            ->join('user_roles', 'user_roles.user_id', '=', 'users.id')
            ->where('user_roles.role_id', $villageAdminRoleId)
            ->where('users.is_active', true)
            ->whereNotNull('user_village_assignments.village_id')
            ->select('user_village_assignments.village_id');

        $villages = DB::table('villages')
            ->where('district_id', $validated['district_id'])
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->whereNotIn('id', $connectedVillageIds)
            ->whereNotIn('id', DB::table('village_registration_requests')
                ->where('status', 'pending')
                ->whereNotNull('village_id')
                ->select('village_id'))
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        return response()->json([
            'success' => true,
            'message' => 'Daftar desa yang belum memiliki admin.',
            'data' => $villages,
        ]);
    }

    public function villages(Request $request): JsonResponse
    {
        $latestPublishedProfiles = DB::table('village_profiles')
            ->select('village_id')
            ->selectRaw('MAX(id) as id')
            ->where('status', 'published')
            ->whereNull('deleted_at')
            ->groupBy('village_id');

        $query = DB::table('villages')
            ->join('districts', 'villages.district_id', '=', 'districts.id')
            ->join('regencies', 'districts.regency_id', '=', 'regencies.id')
            ->join('provinces', 'regencies.province_id', '=', 'provinces.id')
            ->leftJoinSub($latestPublishedProfiles, 'latest_profiles', function ($join) {
                $join->on('villages.id', '=', 'latest_profiles.village_id');
            })
            ->leftJoin('village_profiles as profile', 'profile.id', '=', 'latest_profiles.id')
            ->whereNull('villages.deleted_at')
            ->where('villages.is_active', true)
            ->whereNotNull('profile.id')
            ->where('profile.status', 'published')
            ->whereNotNull('profile.address')
            ->whereNotNull('profile.latitude')
            ->whereNotNull('profile.longitude')
            ->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('user_village_assignments as assignments')
                    ->join('users', 'users.id', '=', 'assignments.user_id')
                    ->join('user_roles', 'user_roles.user_id', '=', 'users.id')
                    ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                    ->whereColumn('assignments.village_id', 'villages.id')
                    ->where('roles.name', 'village_admin')
                    ->where('users.is_active', true);
            })
            ->select(
                'villages.id',
                'villages.code',
                'villages.name',
                'villages.is_active',
                DB::raw('1 as is_connected'),
                'districts.id as district_id',
                'districts.name as district_name',
                'regencies.id as regency_id',
                'regencies.name as regency_name',
                'provinces.id as province_id',
                'provinces.name as province_name',
                'profile.address',
                'profile.maps_url',
                'profile.latitude',
                'profile.longitude',
                'profile.population_count as population',
                'profile.area_hectares as area',
                'profile.history',
                'profile.vision',
                'profile.mission',
                'profile.contact_phone as phone',
                'profile.contact_email as email',
                'profile.image'
            );

        if ($request->filled('regency_id')) {
            $query->where('regencies.id', (int) $request->query('regency_id'));
        }

        if ($request->filled('district_id')) {
            $query->where('districts.id', (int) $request->query('district_id'));
        }

        if ($request->filled('search')) {
            $search = '%'.$request->query('search').'%';
            $query->where('villages.name', 'like', $search);
        }

        $perPage = min(max((int) $request->query('per_page', 12), 1), 100);
        $paginator = $query->orderBy('villages.name')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Daftar desa.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function showVillageProfile(int $villageId): JsonResponse
    {
        $villageAdminRoleId = DB::table('roles')->where('name', 'village_admin')->value('id');
        $isConnected = DB::table('user_village_assignments')
            ->join('users', 'users.id', '=', 'user_village_assignments.user_id')
            ->join('user_roles', 'user_roles.user_id', '=', 'users.id')
            ->where('user_roles.role_id', $villageAdminRoleId)
            ->where('user_village_assignments.village_id', $villageId)
            ->where('users.is_active', true)
            ->exists();
        $village = DB::table('villages')
            ->join('districts', 'villages.district_id', '=', 'districts.id')
            ->join('regencies', 'districts.regency_id', '=', 'regencies.id')
            ->join('provinces', 'regencies.province_id', '=', 'provinces.id')
            ->where('villages.id', $villageId)
            ->whereNull('villages.deleted_at')
            ->where('villages.is_active', true)
            ->select(
                'villages.*',
                'districts.name as district_name',
                'regencies.name as regency_name',
                'provinces.name as province_name'
            )
            ->first();

        if (!$village) {
            return response()->json([
                'success' => false,
                'message' => 'Desa tidak ditemukan.',
            ], 404);
        }

        $profile = DB::table('village_profiles')
            ->where('village_id', $villageId)
            ->where('status', 'published')
            ->whereNull('deleted_at')
            ->latest('id')
            ->first();

        if (!$isConnected || !$profile || !$profile->address
            || $profile->latitude === null || $profile->longitude === null) {
            return response()->json([
                'success' => false,
                'message' => 'Portal desa belum terbit atau belum memiliki akun admin aktif.',
            ], 404);
        }

        $facilities = DB::table('village_facilities')
            ->where('village_id', $villageId)
            ->whereNull('deleted_at')
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Detail profil desa.',
            'data' => [
                'village' => $village,
                'profile' => $profile,
                'facilities' => $facilities,
            ],
        ]);
    }

    public function upsertVillageProfile(Request $request, int $villageId): JsonResponse
    {
        $user = $request->user();

        if (!$this->scopeService->canAccessVillage($user->id, $villageId)) {
            return response()->json([
                'success' => false,
                'message' => 'Scope wilayah Anda tidak mencakup desa ini.',
            ], 403);
        }

        $villageExists = DB::table('villages')->where('id', $villageId)->whereNull('deleted_at')->exists();
        if (!$villageExists) {
            return response()->json([
                'success' => false,
                'message' => 'Desa tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'history' => ['nullable', 'string'],
            'vision' => ['nullable', 'string'],
            'mission' => ['nullable', 'string'],
            'government_structure' => ['nullable', 'array'],
            'area_hectares' => ['nullable', 'numeric', 'min:0'],
            'population_count' => ['nullable', 'integer', 'min:0'],
            'hamlet_count' => ['nullable', 'integer', 'min:0'],
            'latitude' => ['nullable', 'required_if:status,published', 'required_with:longitude,address', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_if:status,published', 'required_with:latitude,address', 'numeric', 'between:-180,180'],
            'address' => ['nullable', 'required_if:status,published', 'required_with:latitude,longitude', 'string', 'max:2000'],
            'maps_url' => ['required', 'string', 'url', 'max:2048'],
            'image' => ['nullable', 'string', 'max:1500000', 'regex:/^data:image\/jpeg;base64,[A-Za-z0-9+\/]+={0,2}$/'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'contact_email' => ['nullable', 'required_if:status,published', 'email', 'max:255'],
            'status' => ['required', 'string', Rule::in(['draft', 'published', 'archived'])],
        ]);

        if (!$this->isGoogleMapsUrl($validated['maps_url'])) {
            throw ValidationException::withMessages([
                'maps_url' => ['Masukkan tautan lokasi Google Maps yang valid.'],
            ]);
        }

        $now = now();
        $published = DB::table('village_profiles')
            ->where('village_id', $villageId)
            ->where('status', 'published')
            ->whereNull('deleted_at')
            ->latest('id')
            ->first();
        $draft = DB::table('village_profiles')
            ->where('village_id', $villageId)
            ->where('status', 'draft')
            ->whereNull('deleted_at')
            ->latest('id')
            ->first();
        $isVillageAdmin = DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.user_id', $user->id)
            ->where('roles.name', 'village_admin')
            ->exists();
        $canPublish = $isVillageAdmin
            || $this->scopeService->userHasPermission($user->id, 'regions.manage');
        $status = $canPublish ? $validated['status'] : 'draft';
        $existing = $status === 'draft'
            ? $draft
            : ($draft ?? ($canPublish ? $published : null));
        if ($status === 'published' && empty($validated['image']) && empty($existing->image ?? null)) {
            throw ValidationException::withMessages([
                'image' => ['Unggah foto profil desa sebelum menerbitkan profil.'],
            ]);
        }
        $image = !empty($validated['image'])
            ? $this->imageStorage->storeJpegDataUrl($validated['image'], 'villages')
            : ($existing->image ?? null);
        $currentVillageName = DB::table('villages')->where('id', $villageId)->value('name');

        $payload = [
            'village_name' => $validated['name'] ?? ($existing->village_name ?? $currentVillageName),
            'history' => $validated['history'] ?? ($existing->history ?? null),
            'vision' => $validated['vision'] ?? ($existing->vision ?? null),
            'mission' => $validated['mission'] ?? ($existing->mission ?? null),
            'government_structure' => array_key_exists('government_structure', $validated)
                ? json_encode($validated['government_structure'])
                : ($existing->government_structure ?? null),
            'area_hectares' => $validated['area_hectares'] ?? ($existing->area_hectares ?? null),
            'population_count' => $validated['population_count'] ?? ($existing->population_count ?? null),
            'hamlet_count' => $validated['hamlet_count'] ?? ($existing->hamlet_count ?? null),
            'latitude' => $validated['latitude'] ?? ($existing->latitude ?? null),
            'longitude' => $validated['longitude'] ?? ($existing->longitude ?? null),
            'address' => $validated['address'] ?? ($existing->address ?? null),
            'maps_url' => $validated['maps_url'],
            'image' => $image,
            'contact_phone' => $validated['contact_phone'] ?? ($existing->contact_phone ?? null),
            'contact_email' => $validated['contact_email'] ?? ($existing->contact_email ?? null),
            'status' => $status,
            'updated_at' => $now,
        ];

        [$profileId, $action] = DB::transaction(function () use ($existing, $payload, $status, $villageId, $now) {
            if (in_array($status, ['published', 'archived'], true)) {
                DB::table('village_profiles')
                    ->where('village_id', $villageId)
                    ->where('status', 'published')
                    ->whereNull('deleted_at')
                    ->when($existing, fn ($query) => $query->where('id', '!=', $existing->id))
                    ->update(['status' => 'archived', 'updated_at' => $now]);
            }

            if ($status === 'published') {
                DB::table('villages')->where('id', $villageId)->update([
                    'name' => $payload['village_name'],
                    'updated_at' => $now,
                ]);
            }

            if ($existing) {
                DB::table('village_profiles')->where('id', $existing->id)->update($payload);
                return [$existing->id, 'village_profile.updated'];
            }

            $payload['village_id'] = $villageId;
            $payload['created_at'] = $now;
            return [DB::table('village_profiles')->insertGetId($payload), 'village_profile.created'];
        });

        $this->scopeService->logAudit(
            $user->id,
            $action,
            'village_profiles',
            $profileId,
            $existing ? (array) $existing : null,
            $payload,
            $request->ip(),
            $request->userAgent()
        );

        if ($status === 'draft' && (!$existing || $existing->status !== 'draft')) {
            $this->notificationService->notifyContentReviewers(
                $villageId,
                (int) $user->id,
                'Profil desa',
                $payload['village_name']
            );
        }

        $updated = DB::table('village_profiles')->find($profileId);

        return response()->json([
            'success' => true,
            'message' => 'Profil desa berhasil disimpan.',
            'data' => $updated,
        ]);
    }

    private function isGoogleMapsUrl(string $url): bool
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);

        if ($scheme !== 'https') {
            return false;
        }

        if (in_array($host, ['maps.app.goo.gl', 'goo.gl'], true)) {
            return true;
        }

        return preg_match('/(^|\\.)google\\.(com|co\\.[a-z]{2})$/', $host) === 1
            && str_starts_with($path, '/maps');
    }
}