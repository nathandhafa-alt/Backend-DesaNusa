<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccessScopeService;
use App\Services\ImageStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class TourismController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly ImageStorage $imageStorage
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = DB::table('tourism_destinations')
            ->join('villages', 'tourism_destinations.village_id', '=', 'villages.id')
            ->leftJoin('tourism_categories', 'tourism_destinations.tourism_category_id', '=', 'tourism_categories.id')
            ->whereNull('tourism_destinations.deleted_at')
            ->whereNull('villages.deleted_at')
            ->where('villages.is_active', true)
            ->select(
                'tourism_destinations.id',
                'tourism_destinations.village_id',
                'tourism_destinations.tourism_category_id',
                'tourism_destinations.name',
                'tourism_destinations.slug',
                'tourism_destinations.image',
                'tourism_destinations.description',
                'tourism_destinations.address',
                'tourism_destinations.latitude',
                'tourism_destinations.longitude',
                'tourism_destinations.ticket_price',
                'tourism_destinations.operational_hours',
                'tourism_destinations.access_info',
                'tourism_destinations.homestay_info',
                'tourism_destinations.manager_name',
                'tourism_destinations.manager_contact',
                'tourism_destinations.operation_status',
                'tourism_destinations.publication_status',
                'tourism_destinations.created_at',
                'tourism_destinations.updated_at',
                'villages.name as village_name',
                'tourism_categories.name as category_name'
            );

        if (!$request->boolean('all_status')) {
            $query->where('tourism_destinations.publication_status', 'published');
        } elseif (!$request->user()) {
            return response()->json(['success' => false, 'message' => 'Autentikasi diperlukan.'], 401);
        } else {
            $allowed = $this->scopeService->getAllowedVillageIds($request->user()->id);
            if ($allowed !== null) {
                $query->whereIn('tourism_destinations.village_id', $allowed);
            }
        }

        if ($request->filled('village_id')) {
            $query->where('tourism_destinations.village_id', (int) $request->query('village_id'));
        }

        if ($request->filled('category_id')) {
            $query->where('tourism_destinations.tourism_category_id', (int) $request->query('category_id'));
        }

        if ($request->filled('search')) {
            $s = '%'.$request->query('search').'%';
            $query->where('tourism_destinations.name', 'like', $s);
        }

        $perPage = min(max((int) $request->query('per_page', 12), 1), 100);
        $paginator = $query->orderByDesc('tourism_destinations.id')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Daftar destinasi wisata.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function categories(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Kategori wisata.',
            'data' => DB::table('tourism_categories')->select('id', 'name')->orderBy('name')->get(),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $destination = DB::table('tourism_destinations')
            ->join('villages', 'tourism_destinations.village_id', '=', 'villages.id')
            ->leftJoin('tourism_categories', 'tourism_destinations.tourism_category_id', '=', 'tourism_categories.id')
            ->where('tourism_destinations.id', $id)
            ->where('tourism_destinations.publication_status', 'published')
            ->whereNull('tourism_destinations.deleted_at')
            ->whereNull('villages.deleted_at')
            ->where('villages.is_active', true)
            ->select(
                'tourism_destinations.id',
                'tourism_destinations.village_id',
                'tourism_destinations.tourism_category_id',
                'tourism_destinations.name',
                'tourism_destinations.slug',
                'tourism_destinations.image',
                'tourism_destinations.description',
                'tourism_destinations.address',
                'tourism_destinations.latitude',
                'tourism_destinations.longitude',
                'tourism_destinations.ticket_price',
                'tourism_destinations.operational_hours',
                'tourism_destinations.access_info',
                'tourism_destinations.homestay_info',
                'tourism_destinations.manager_name',
                'tourism_destinations.manager_contact',
                'tourism_destinations.operation_status',
                'tourism_destinations.publication_status',
                'tourism_destinations.created_at',
                'tourism_destinations.updated_at',
                'villages.name as village_name',
                'tourism_categories.name as category_name'
            )
            ->first();

        if (!$destination) {
            return response()->json(['success' => false, 'message' => 'Destinasi tidak ditemukan.'], 404);
        }

        $facilities = DB::table('tourism_facilities')->where('tourism_destination_id', $id)->get();
        $packages = DB::table('tourism_packages')->where('tourism_destination_id', $id)->where('is_active', true)->get();
        $reviews = DB::table('tourism_reviews')->where('tourism_destination_id', $id)->where('status', 'approved')->latest('id')->get();

        return response()->json([
            'success' => true,
            'message' => 'Detail destinasi wisata.',
            'data' => [
                'destination' => $destination,
                'facilities' => $facilities,
                'packages' => $packages,
                'reviews' => $reviews,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'village_id' => ['required', 'integer', 'exists:villages,id'],
            'tourism_category_id' => ['nullable', 'integer', 'exists:tourism_categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'image' => ['required', 'string', 'max:1500000', 'regex:/^data:image\/jpeg;base64,[A-Za-z0-9+\/]+={0,2}$/'],
            'submission_note' => ['nullable', 'string', 'max:2000'],
            'description' => ['nullable', 'string'],
            'address' => ['nullable', 'string'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'ticket_price' => ['nullable', 'numeric', 'min:0'],
            'operational_hours' => ['nullable', 'string', 'max:255'],
            'access_info' => ['nullable', 'string'],
            'homestay_info' => ['nullable', 'string'],
            'manager_name' => ['nullable', 'string', 'max:255'],
            'manager_contact' => ['nullable', 'string', 'max:50'],
            'operation_status' => ['nullable', Rule::in(['active', 'inactive', 'in_development'])],
            'publication_status' => ['nullable', Rule::in(['draft', 'review', 'published', 'archived'])],
        ]);

        if (!$this->scopeService->canAccessVillage($user->id, (int) $validated['village_id'])) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        $publicationStatus = $this->scopeService->userHasPermission($user->id, 'regions.manage')
            ? ($validated['publication_status'] ?? 'draft')
            : 'review';
        $validated['image'] = $this->imageStorage->storeJpegDataUrl($validated['image'], 'tourism');
        $now = now();
        $id = DB::transaction(function () use ($validated, $publicationStatus, $now) {
            $id = DB::table('tourism_destinations')->insertGetId([
                'village_id' => $validated['village_id'],
                'tourism_category_id' => $validated['tourism_category_id'] ?? null,
                'name' => $validated['name'],
                'slug' => (Str::slug($validated['name']) ?: 'wisata').'-'.Str::lower(Str::random(6)),
                'image' => $validated['image'],
                'submission_note' => $validated['submission_note'] ?? null,
                'description' => $validated['description'] ?? null,
                'address' => $validated['address'] ?? null,
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'ticket_price' => $validated['ticket_price'] ?? null,
                'operational_hours' => $validated['operational_hours'] ?? null,
                'access_info' => $validated['access_info'] ?? null,
                'homestay_info' => $validated['homestay_info'] ?? null,
                'manager_name' => $validated['manager_name'] ?? null,
                'manager_contact' => $validated['manager_contact'] ?? null,
                'operation_status' => $validated['operation_status'] ?? 'active',
                'publication_status' => $publicationStatus,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($publicationStatus === 'review') {
                $this->notifySuperAdminsOfSubmission(
                    (int) $validated['village_id'],
                    $validated['name'],
                    $validated['submission_note'] ?? null
                );
            }

            return $id;
        });

        return response()->json([
            'success' => true,
            'message' => 'Destinasi wisata berhasil ditambahkan.',
            'data' => DB::table('tourism_destinations')->find($id),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $existing = DB::table('tourism_destinations')->where('id', $id)->whereNull('deleted_at')->first();

        if (!$existing) {
            return response()->json(['success' => false, 'message' => 'Destinasi tidak ditemukan.'], 404);
        }

        if (!$this->scopeService->canAccessVillage($user->id, (int) $existing->village_id)) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        $validated = $request->validate([
            'tourism_category_id' => ['nullable', 'integer', 'exists:tourism_categories,id'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'image' => ['sometimes', 'nullable', 'string', 'max:1500000', 'regex:/^data:image\/jpeg;base64,[A-Za-z0-9+\/]+={0,2}$/'],
            'description' => ['nullable', 'string'],
            'address' => ['nullable', 'string'],
            'ticket_price' => ['nullable', 'numeric', 'min:0'],
            'operational_hours' => ['nullable', 'string', 'max:255'],
            'operation_status' => ['sometimes', Rule::in(['active', 'inactive', 'in_development'])],
            'publication_status' => ['sometimes', Rule::in(['draft', 'review', 'published', 'archived'])],
        ]);

        if (!$this->scopeService->userHasPermission($user->id, 'regions.manage')) {
            $validated['publication_status'] = 'review';
        }
        if (isset($validated['image'])) {
            $validated['image'] = $this->imageStorage->storeJpegDataUrl($validated['image'], 'tourism');
        }
        DB::table('tourism_destinations')->where('id', $id)->update(array_merge($validated, ['updated_at' => now()]));
        if (($validated['publication_status'] ?? null) === 'review') {
            $this->notifySuperAdminsOfSubmission((int) $existing->village_id, (string) ($validated['name'] ?? $existing->name));
        }

        return response()->json([
            'success' => true,
            'message' => 'Destinasi wisata diperbarui.',
            'data' => DB::table('tourism_destinations')->find($id),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $existing = DB::table('tourism_destinations')->where('id', $id)->whereNull('deleted_at')->first();

        if (!$existing) {
            return response()->json(['success' => false, 'message' => 'Destinasi tidak ditemukan.'], 404);
        }

        if (!$this->scopeService->canAccessVillage($user->id, (int) $existing->village_id)) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        DB::table('tourism_destinations')->where('id', $id)->update([
            'publication_status' => 'archived',
            'deleted_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Destinasi wisata diarsipkan.']);
    }

    public function storeReview(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $exists = DB::table('tourism_destinations')->where('id', $id)->whereNull('deleted_at')->exists();

        if (!$exists) {
            return response()->json(['success' => false, 'message' => 'Destinasi tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $now = now();
        $reviewId = DB::table('tourism_reviews')->insertGetId([
            'tourism_destination_id' => $id,
            'user_id' => $user->id,
            'reviewer_name' => $user->name,
            'rating' => $validated['rating'],
            'comment' => $validated['comment'] ?? null,
            'status' => 'approved',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Ulasan berhasil dikirim.',
            'data' => DB::table('tourism_reviews')->find($reviewId),
        ], 201);
    }

    private function notifySuperAdminsOfSubmission(
        int $villageId,
        string $destinationName,
        ?string $submissionNote = null
    ): void
    {
        $villageName = (string) DB::table('villages')->where('id', $villageId)->value('name');
        $userIds = DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->join('users', 'users.id', '=', 'user_roles.user_id')
            ->where('roles.name', 'super_admin')
            ->where('users.is_active', true)
            ->whereNull('users.deleted_at')
            ->pluck('users.id');
        $now = now();

        foreach ($userIds as $userId) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => 'tourism_submission',
                'notifiable_type' => \App\Models\User::class,
                'notifiable_id' => $userId,
                'data' => json_encode([
                    'title' => 'Destinasi wisata menunggu persetujuan',
                    'message' => sprintf(
                        '"%s" dari Desa %s menunggu persetujuan Super Admin.%s',
                        $destinationName,
                        $villageName,
                        $submissionNote ? ' Pesan: '.$submissionNote : ''
                    ),
                    'link' => '/dashboard/persetujuan-konten',
                ]),
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}