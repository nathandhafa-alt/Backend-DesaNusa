<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccessScopeService;
use App\Services\ImageStorage;
use App\Services\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class VillagePotentialController extends Controller
{
    private const CATEGORIES = [
        'agriculture',
        'plantation',
        'fishery',
        'livestock',
        'natural_resources',
        'local_craft',
        'culture_tradition',
        'human_resources',
        'education',
        'other_economy',
    ];

    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly ImageStorage $imageStorage,
        private readonly NotificationService $notificationService
    )
    {
    }

    public function index(Request $request): JsonResponse
    {
        $query = DB::table('village_potentials')
            ->join('villages', 'village_potentials.village_id', '=', 'villages.id')
            ->whereNull('village_potentials.deleted_at')
            ->select(
                'village_potentials.*',
                'villages.name as village_name',
                'villages.code as village_code'
            );

        if (!$request->boolean('all_status')) {
            $query->where('village_potentials.status', 'published');
        } elseif (!$request->user()) {
            return response()->json(['success' => false, 'message' => 'Autentikasi diperlukan.'], 401);
        } else {
            $allowed = $this->scopeService->getAllowedVillageIds($request->user()->id);
            if ($allowed !== null) {
                $query->whereIn('village_potentials.village_id', $allowed);
            }
        }

        if ($request->filled('village_id')) {
            $query->where('village_potentials.village_id', (int) $request->query('village_id'));
        }

        if ($request->filled('category')) {
            $query->where('village_potentials.category', $request->query('category'));
        }

        if ($request->filled('search')) {
            $search = '%'.$request->query('search').'%';
            $query->where(function ($q) use ($search) {
                $q->where('village_potentials.title', 'like', $search)
                    ->orWhere('village_potentials.description', 'like', $search);
            });
        }

        $perPage = min(max((int) $request->query('per_page', 12), 1), 100);
        $paginator = $query->orderByDesc('village_potentials.id')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Daftar potensi desa.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $potential = DB::table('village_potentials')
            ->join('villages', 'village_potentials.village_id', '=', 'villages.id')
            ->where('village_potentials.id', $id)
            ->whereNull('village_potentials.deleted_at')
            ->select(
                'village_potentials.*',
                'villages.name as village_name',
                'villages.code as village_code'
            )
            ->first();

        if (!$potential) {
            return response()->json([
                'success' => false,
                'message' => 'Data potensi desa tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail potensi desa.',
            'data' => $potential,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'village_id' => ['required', 'integer', 'exists:villages,id'],
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', Rule::in(self::CATEGORIES)],
            'image' => ['required', 'string', 'max:8000000', 'regex:/^data:image\/jpeg;base64,[A-Za-z0-9+\/]+={0,2}$/'],
            'description' => ['nullable', 'string'],
            'current_condition' => ['nullable', 'string'],
            'development_status' => ['nullable', 'string', 'max:100'],
            'development_needs' => ['nullable', 'string'],
            'estimated_scale' => ['nullable', 'string', 'max:255'],
            'location_details' => ['nullable', 'string'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'status' => ['nullable', 'string', Rule::in(['draft', 'published', 'archived'])],
        ]);

        $villageId = (int) $validated['village_id'];
        if (!$this->scopeService->canAccessVillage($user->id, $villageId)) {
            return response()->json([
                'success' => false,
                'message' => 'Scope wilayah Anda tidak mencakup desa ini.',
            ], 403);
        }

        $now = now();
        $slugBase = Str::slug($validated['title']) ?: 'potensi-desa';
        $slug = $slugBase.'-'.Str::lower(Str::random(6));
        $imagePath = $this->imageStorage->storeJpegDataUrl($validated['image'], 'potentials');

        $payload = [
            'village_id' => $villageId,
            'title' => $validated['title'],
            'slug' => $slug,
            'category' => $validated['category'],
            'image' => $imagePath,
            'description' => $validated['description'] ?? null,
            'current_condition' => $validated['current_condition'] ?? null,
            'development_status' => $validated['development_status'] ?? null,
            'development_needs' => $validated['development_needs'] ?? null,
            'estimated_scale' => $validated['estimated_scale'] ?? null,
            'location_details' => $validated['location_details'] ?? null,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'status' => $this->scopeService->userHasPermission($user->id, 'regions.manage')
                ? ($validated['status'] ?? 'draft')
                : 'draft',
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $id = DB::table('village_potentials')->insertGetId($payload);

        $this->scopeService->logAudit(
            $user->id,
            'village_potential.created',
            'village_potentials',
            $id,
            null,
            $payload,
            $request->ip(),
            $request->userAgent()
        );

        if ($payload['status'] === 'draft') {
            $this->notificationService->notifyContentReviewers(
                $villageId,
                (int) $user->id,
                'Potensi desa',
                $payload['title']
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Potensi desa berhasil ditambahkan.',
            'data' => DB::table('village_potentials')->find($id),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $existing = DB::table('village_potentials')->where('id', $id)->whereNull('deleted_at')->first();

        if (!$existing) {
            return response()->json([
                'success' => false,
                'message' => 'Data potensi desa tidak ditemukan.',
            ], 404);
        }

        if (!$this->scopeService->canAccessVillage($user->id, (int) $existing->village_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Scope wilayah Anda tidak mencakup desa ini.',
            ], 403);
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'category' => ['sometimes', 'required', 'string', Rule::in(self::CATEGORIES)],
            'image' => ['sometimes', 'required', 'string', 'max:8000000', 'regex:/^data:image\/jpeg;base64,[A-Za-z0-9+\/]+={0,2}$/'],
            'description' => ['nullable', 'string'],
            'current_condition' => ['nullable', 'string'],
            'development_status' => ['nullable', 'string', 'max:100'],
            'development_needs' => ['nullable', 'string'],
            'estimated_scale' => ['nullable', 'string', 'max:255'],
            'location_details' => ['nullable', 'string'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'status' => ['sometimes', 'required', 'string', Rule::in(['draft', 'published', 'archived'])],
        ]);

        if (!$this->scopeService->userHasPermission($user->id, 'regions.manage')) {
            $validated['status'] = 'draft';
        }
        if (isset($validated['image'])) {
            $validated['image'] = $this->imageStorage->storeJpegDataUrl($validated['image'], 'potentials');
        }
        $payload = array_merge($validated, ['updated_at' => now()]);
        DB::table('village_potentials')->where('id', $id)->update($payload);

        if (($payload['status'] ?? $existing->status) === 'draft' && $existing->status !== 'draft') {
            $this->notificationService->notifyContentReviewers(
                (int) $existing->village_id,
                (int) $user->id,
                'Potensi desa',
                $payload['title'] ?? $existing->title
            );
        }

        $this->scopeService->logAudit(
            $user->id,
            'village_potential.updated',
            'village_potentials',
            $id,
            (array) $existing,
            $payload,
            $request->ip(),
            $request->userAgent()
        );

        return response()->json([
            'success' => true,
            'message' => 'Potensi desa berhasil diperbarui.',
            'data' => DB::table('village_potentials')->find($id),
        ]);
    }

    public function archive(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $existing = DB::table('village_potentials')->where('id', $id)->whereNull('deleted_at')->first();

        if (!$existing) {
            return response()->json([
                'success' => false,
                'message' => 'Data potensi desa tidak ditemukan.',
            ], 404);
        }

        if (!$this->scopeService->canAccessVillage($user->id, (int) $existing->village_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Scope wilayah Anda tidak mencakup desa ini.',
            ], 403);
        }

        $now = now();
        DB::table('village_potentials')->where('id', $id)->update([
            'status' => 'archived',
            'deleted_at' => $now,
            'updated_at' => $now,
        ]);

        $this->scopeService->logAudit(
            $user->id,
            'village_potential.archived',
            'village_potentials',
            $id,
            (array) $existing,
            ['status' => 'archived', 'deleted_at' => (string) $now],
            $request->ip(),
            $request->userAgent()
        );

        return response()->json([
            'success' => true,
            'message' => 'Potensi desa berhasil diarsipkan.',
        ]);
    }
}