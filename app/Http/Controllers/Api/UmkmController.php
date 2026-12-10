<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccessScopeService;
use App\Services\ImageStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UmkmController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly ImageStorage $imageStorage
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $user = Auth::guard('sanctum')->user();
        $query = DB::table('umkms')
            ->join('villages', 'umkms.village_id', '=', 'villages.id')
            ->leftJoin('umkm_categories', 'umkms.umkm_category_id', '=', 'umkm_categories.id')
            ->leftJoin('users as owners', 'umkms.owner_id', '=', 'owners.id')
            ->whereNull('umkms.deleted_at')
            ->select(
                'umkms.*',
                'villages.name as village_name',
                'owners.name as owner_name',
                'umkm_categories.name as category_name'
            );

        if (!$request->boolean('include_unverified')) {
            $query->where('umkms.status', 'published')
                ->where('umkms.verification_status', 'verified');
        } elseif (!$user) {
            return response()->json(['success' => false, 'message' => 'Autentikasi diperlukan.'], 401);
        } elseif (
            $this->scopeService->userHasPermission($user->id, 'umkm.manage_own')
            && !$this->scopeService->userHasPermission($user->id, 'analytics.view')
        ) {
            $query->where('umkms.owner_id', $user->id);
        } else {
            $allowed = $this->scopeService->getAllowedVillageIds($user->id);
            if ($allowed !== null) {
                $query->whereIn('umkms.village_id', $allowed);
            }
        }

        if ($request->filled('village_id')) {
            $query->where('umkms.village_id', (int) $request->query('village_id'));
        }

        if ($request->filled('category_id')) {
            $query->where('umkms.umkm_category_id', (int) $request->query('category_id'));
        }

        if ($request->filled('search')) {
            $s = '%'.$request->query('search').'%';
            $query->where('umkms.name', 'like', $s);
        }

        $perPage = min(max((int) $request->query('per_page', 12), 1), 100);
        $paginator = $query->orderByDesc('umkms.id')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Daftar UMKM.',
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
            'message' => 'Kategori UMKM.',
            'data' => DB::table('umkm_categories')->select('id', 'name')->orderBy('name')->get(),
        ]);
    }

    public function productsIndex(Request $request): JsonResponse
    {
        $query = $this->productRowsQuery()
            ->join('umkms', 'products.umkm_id', '=', 'umkms.id')
            ->whereNull('products.deleted_at')
            ->whereNull('umkms.deleted_at')
            ->where('umkms.status', 'published')
            ->where('umkms.verification_status', 'verified')
            ->where('products.availability_status', '!=', 'archived')
            ->select('products.*', 'primary_images.image', 'umkms.name as umkm_name', 'umkms.village_id');

        if ($request->filled('umkm_id')) {
            $query->where('products.umkm_id', (int) $request->query('umkm_id'));
        }

        $perPage = min(max((int) $request->query('per_page', 12), 1), 100);
        $paginator = $query->orderByDesc('products.id')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Daftar produk UMKM.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function productsForUmkm(Request $request, int $umkmId): JsonResponse
    {
        $umkm = DB::table('umkms')->where('id', $umkmId)->whereNull('deleted_at')->first();
        if (!$umkm) {
            return response()->json(['success' => false, 'message' => 'UMKM tidak ditemukan.'], 404);
        }

        $user = $request->user();
        $isOwner = (int) $umkm->owner_id === (int) $user->id;
        $isAdminInScope = $this->scopeService->userHasPermission($user->id, 'umkm.verify')
            && $this->scopeService->canAccessVillage($user->id, (int) $umkm->village_id);
        if (!$isOwner && !$isAdminInScope) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        $query = $this->productRowsQuery()
            ->join('umkms', 'products.umkm_id', '=', 'umkms.id')
            ->where('products.umkm_id', $umkmId)
            ->whereNull('products.deleted_at');
        $query->addSelect('umkms.name as umkm_name');
        if (!$request->boolean('include_unavailable')) {
            $query->where('products.availability_status', '!=', 'archived');
        }

        $perPage = min(max((int) $request->query('per_page', 100), 1), 100);
        $paginator = $query->orderByDesc('products.id')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Daftar produk UMKM.',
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
        $umkm = DB::table('umkms')
            ->join('villages', 'umkms.village_id', '=', 'villages.id')
            ->leftJoin('umkm_categories', 'umkms.umkm_category_id', '=', 'umkm_categories.id')
            ->where('umkms.id', $id)
            ->where('umkms.status', 'published')
            ->where('umkms.verification_status', 'verified')
            ->whereNull('umkms.deleted_at')
            ->select('umkms.*', 'villages.name as village_name', 'umkm_categories.name as category_name')
            ->first();

        if (!$umkm) {
            return response()->json(['success' => false, 'message' => 'UMKM tidak ditemukan.'], 404);
        }

        $products = $this->productRowsQuery()
            ->where('umkm_id', $id)
            ->whereNull('deleted_at')
            ->where('availability_status', '!=', 'archived')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Detail UMKM.',
            'data' => [
                'umkm' => $umkm,
                'products' => $products,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'village_id' => ['required', 'integer', 'exists:villages,id'],
            'umkm_category_id' => ['nullable', 'integer', 'exists:umkm_categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'address' => ['nullable', 'string'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'image' => ['required', 'string', 'max:8000000'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'contact_whatsapp' => ['nullable', 'string', 'max:30'],
            'external_link' => ['nullable', 'url', 'max:255'],
        ]);
        $villageId = (int) $validated['village_id'];
        $hasVillageAssignment = DB::table('user_village_assignments')
            ->where('user_id', $user->id)
            ->where('village_id', $villageId)
            ->where('scope_type', 'village')
            ->exists();
        if (!$hasVillageAssignment) {
            return response()->json([
                'success' => false,
                'message' => 'Anda hanya dapat mendaftarkan UMKM untuk desa yang terhubung ke akun Anda.',
            ], 403);
        }

        $now = now();
        $slug = (Str::slug($validated['name']) ?: 'umkm').'-'.Str::lower(Str::random(6));
        $imagePath = $this->imageStorage->storeJpegDataUrl($validated['image'], 'umkm');

        $id = DB::transaction(function () use ($validated, $user, $now, $slug, $imagePath, $villageId, $request) {
            $id = DB::table('umkms')->insertGetId([
                'village_id' => $villageId,
                'owner_id' => $user->id,
                'umkm_category_id' => $validated['umkm_category_id'] ?? null,
                'name' => $validated['name'],
                'slug' => $slug,
                'description' => $validated['description'] ?? null,
                'image' => $imagePath,
                'address' => $validated['address'] ?? null,
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'contact_phone' => $validated['contact_phone'] ?? null,
                'contact_whatsapp' => $validated['contact_whatsapp'] ?? null,
                'external_link' => $validated['external_link'] ?? null,
                'verification_status' => 'pending',
                'status' => 'draft',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->notifyVillageAdminsOfSubmission($villageId, $id, $validated['name']);
            $this->scopeService->logAudit(
                (int) $user->id,
                'umkm.submitted',
                'umkms',
                $id,
                null,
                (array) DB::table('umkms')->find($id),
                $request->ip(),
                $request->userAgent()
            );

            return $id;
        });

        return response()->json([
            'success' => true,
            'message' => 'UMKM berhasil didaftarkan dan menunggu verifikasi.',
            'data' => DB::table('umkms')->find($id),
        ], 201);
    }

    public function storeForAdmin(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'village_id' => ['required', 'integer', 'exists:villages,id'],
            'umkm_category_id' => ['nullable', 'integer', 'exists:umkm_categories,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'address' => ['nullable', 'string'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'image' => ['required', 'string', 'max:8000000'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'contact_whatsapp' => ['nullable', 'string', 'max:30'],
            'external_link' => ['nullable', 'url', 'max:255'],
        ]);
        $villageId = (int) $validated['village_id'];

        if (!$this->scopeService->canAccessVillage($user->id, $villageId)) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        if (!empty($validated['owner_id'])) {
            $isEligibleOwner = DB::table('user_roles')
                ->join('roles', 'user_roles.role_id', '=', 'roles.id')
                ->join('user_village_assignments', 'user_roles.user_id', '=', 'user_village_assignments.user_id')
                ->join('users', 'users.id', '=', 'user_roles.user_id')
                ->where('user_roles.user_id', $validated['owner_id'])
                ->where('roles.name', 'umkm_owner')
                ->where('user_village_assignments.village_id', $villageId)
                ->where('users.is_active', true)
                ->whereNull('users.deleted_at')
                ->exists();
            if (!$isEligibleOwner) {
                return response()->json(['success' => false, 'message' => 'Pemilik harus memiliki akun UMKM pada desa yang dipilih.'], 422);
            }
        }

        $now = now();
        $imagePath = $this->imageStorage->storeJpegDataUrl($validated['image'], 'umkm');
        $id = DB::transaction(function () use ($validated, $user, $villageId, $imagePath, $now, $request) {
            $id = DB::table('umkms')->insertGetId([
                'village_id' => $villageId,
                'owner_id' => $validated['owner_id'] ?? null,
                'umkm_category_id' => $validated['umkm_category_id'] ?? null,
                'name' => $validated['name'],
                'slug' => (Str::slug($validated['name']) ?: 'umkm').'-'.Str::lower(Str::random(6)),
                'description' => $validated['description'] ?? null,
                'image' => $imagePath,
                'address' => $validated['address'] ?? null,
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'contact_phone' => $validated['contact_phone'] ?? null,
                'contact_whatsapp' => $validated['contact_whatsapp'] ?? null,
                'external_link' => $validated['external_link'] ?? null,
                'verification_status' => 'verified',
                'status' => 'published',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('umkm_verifications')->insert([
                'umkm_id' => $id,
                'verified_by' => $user->id,
                'status' => 'verified',
                'notes' => null,
                'verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->scopeService->logAudit(
                (int) $user->id,
                'umkm.created',
                'umkms',
                $id,
                null,
                (array) DB::table('umkms')->find($id),
                $request->ip(),
                $request->userAgent()
            );

            return $id;
        });

        return response()->json([
            'success' => true,
            'message' => 'UMKM berhasil ditambahkan dan langsung ditampilkan di halaman umum.',
            'data' => DB::table('umkms')->find($id),
        ], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $umkm = DB::table('umkms')->where('id', $id)->whereNull('deleted_at')->first();

        if (!$umkm) {
            return response()->json(['success' => false, 'message' => 'UMKM tidak ditemukan.'], 404);
        }

        $isOwner = (int) $umkm->owner_id === $user->id;
        $isAdminInScope = $this->scopeService->userHasPermission($user->id, 'umkm.verify')
            && $this->scopeService->canAccessVillage($user->id, (int) $umkm->village_id);

        if (!$isOwner && !$isAdminInScope) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        $validated = $request->validate([
            'umkm_category_id' => ['nullable', 'integer', 'exists:umkm_categories,id'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'address' => ['nullable', 'string'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'contact_whatsapp' => ['nullable', 'string', 'max:30'],
            'external_link' => ['nullable', 'url', 'max:255'],
            'image' => ['nullable', 'string', 'max:8000000'],
            'status' => ['sometimes', 'string', Rule::in(['draft', 'published', 'archived'])],
        ]);

        if (!empty($validated['image']) && $validated['image'] !== $umkm->image) {
            $validated['image'] = $this->imageStorage->storeJpegDataUrl($validated['image'], 'umkm');
        } else {
            unset($validated['image']);
        }
        if (!$this->scopeService->userHasPermission($user->id, 'regions.manage')) {
            $validated['verification_status'] = 'pending';
            $validated['status'] = 'draft';
        }
        $updated = DB::transaction(function () use ($validated, $id, $umkm, $user, $isOwner, $request) {
            DB::table('umkms')->where('id', $id)->update(array_merge($validated, ['updated_at' => now()]));
            if ($isOwner && !$this->scopeService->userHasPermission($user->id, 'regions.manage')) {
                $this->notifyVillageAdminsOfSubmission(
                    (int) $umkm->village_id,
                    $id,
                    (string) ($validated['name'] ?? $umkm->name)
                );
            }

            $updated = DB::table('umkms')->find($id);
            $this->scopeService->logAudit(
                (int) $user->id,
                'umkm.updated',
                'umkms',
                $id,
                (array) $umkm,
                (array) $updated,
                $request->ip(),
                $request->userAgent()
            );

            return $updated;
        });

        return response()->json([
            'success' => true,
            'message' => 'Data UMKM berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    public function verify(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $umkm = DB::table('umkms')->where('id', $id)->whereNull('deleted_at')->first();

        if (!$umkm) {
            return response()->json(['success' => false, 'message' => 'UMKM tidak ditemukan.'], 404);
        }

        if (!$this->scopeService->canAccessVillage($user->id, (int) $umkm->village_id)) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        if (!in_array($umkm->verification_status, ['unverified', 'pending', 'needs_revision'], true)) {
            return response()->json(['success' => false, 'message' => 'UMKM ini tidak lagi menunggu pemeriksaan.'], 409);
        }

        $validated = $request->validate([
            'verification_status' => ['required', Rule::in(['verified', 'needs_revision', 'rejected'])],
            'notes' => ['nullable', 'string'],
        ]);

        $now = now();
        $newStatus = $validated['verification_status'] === 'verified' ? 'published' : 'draft';

        DB::transaction(function () use ($id, $user, $validated, $newStatus, $now, $umkm, $request) {
            DB::table('umkms')->where('id', $id)->update([
                'verification_status' => $validated['verification_status'],
                'status' => $newStatus,
                'updated_at' => $now,
            ]);

            DB::table('umkm_verifications')->insert([
                'umkm_id' => $id,
                'verified_by' => $user->id,
                'status' => $validated['verification_status'],
                'notes' => $validated['notes'] ?? null,
                'verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->notifyUmkmOwnerOfReview(
                $umkm->owner_id === null ? null : (int) $umkm->owner_id,
                (string) $umkm->name,
                $validated['verification_status'],
                $validated['notes'] ?? null
            );
            $this->scopeService->logAudit(
                (int) $user->id,
                'umkm.verified',
                'umkms',
                $id,
                (array) $umkm,
                (array) DB::table('umkms')->find($id),
                $request->ip(),
                $request->userAgent()
            );
        });

        return response()->json([
            'success' => true,
            'message' => 'Status verifikasi UMKM diperbarui.',
            'data' => DB::table('umkms')->find($id),
        ]);
    }

    public function storeProduct(Request $request, int $umkmId): JsonResponse
    {
        $user = $request->user();
        $umkm = DB::table('umkms')->where('id', $umkmId)->whereNull('deleted_at')->first();

        if (!$umkm) {
            return response()->json(['success' => false, 'message' => 'UMKM tidak ditemukan.'], 404);
        }

        $isOwner = (int) $umkm->owner_id === $user->id;
        $isAdminInScope = $this->scopeService->userHasPermission($user->id, 'umkm.verify')
            && $this->scopeService->canAccessVillage($user->id, (int) $umkm->village_id);

        if (!$isOwner && !$isAdminInScope) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['required', 'numeric', 'min:0'],
            'unit' => ['nullable', 'string', 'max:50'],
            'image' => ['required', 'string', 'max:8000000'],
            'availability_status' => ['nullable', Rule::in(['available', 'out_of_stock', 'archived'])],
        ]);

        $now = now();
        $imagePath = $this->imageStorage->storeJpegDataUrl($validated['image'], 'products');
        $productId = DB::transaction(function () use ($umkmId, $validated, $now, $imagePath) {
            $productId = DB::table('products')->insertGetId([
                'umkm_id' => $umkmId,
                'name' => $validated['name'],
                'slug' => (Str::slug($validated['name']) ?: 'produk').'-'.Str::lower(Str::random(6)),
                'description' => $validated['description'] ?? null,
                'price' => $validated['price'],
                'unit' => $validated['unit'] ?? null,
                'availability_status' => $validated['availability_status'] ?? 'available',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('product_images')->insert([
                'product_id' => $productId,
                'path' => $imagePath,
                'is_primary' => true,
                'sort_order' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $productId;
        });

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil ditambahkan.',
            'data' => $this->productRowsQuery()->where('products.id', $productId)->first(),
        ], 201);
    }

    public function updateProduct(Request $request, int $productId): JsonResponse
    {
        $user = $request->user();
        $product = DB::table('products')->where('id', $productId)->whereNull('deleted_at')->first();

        if (!$product) {
            return response()->json(['success' => false, 'message' => 'Produk tidak ditemukan.'], 404);
        }

        $umkm = DB::table('umkms')->find($product->umkm_id);
        $isOwner = $umkm && (int) $umkm->owner_id === $user->id;
        $isAdminInScope = $umkm && $this->scopeService->userHasPermission($user->id, 'umkm.verify')
            && $this->scopeService->canAccessVillage($user->id, (int) $umkm->village_id);

        if (!$isOwner && !$isAdminInScope) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'price' => ['sometimes', 'numeric', 'min:0'],
            'unit' => ['nullable', 'string', 'max:50'],
            'image' => ['nullable', 'string', 'max:8000000'],
            'availability_status' => ['sometimes', Rule::in(['available', 'out_of_stock', 'archived'])],
        ]);

        $currentImage = DB::table('product_images')
            ->where('product_id', $productId)
            ->where('is_primary', true)
            ->orderBy('sort_order')
            ->value('path');
        $imagePath = null;
        if (!empty($validated['image']) && $validated['image'] !== $currentImage) {
            $imagePath = $this->imageStorage->storeJpegDataUrl($validated['image'], 'products');
        }
        unset($validated['image']);
        $now = now();
        DB::transaction(function () use ($productId, $validated, $imagePath, $now) {
            DB::table('products')->where('id', $productId)->update(array_merge($validated, ['updated_at' => $now]));
            if ($imagePath !== null) {
                DB::table('product_images')->where('product_id', $productId)->update([
                    'is_primary' => false,
                    'updated_at' => $now,
                ]);
                DB::table('product_images')->insert([
                    'product_id' => $productId,
                    'path' => $imagePath,
                    'is_primary' => true,
                    'sort_order' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Produk berhasil diperbarui.',
            'data' => $this->productRowsQuery()->where('products.id', $productId)->first(),
        ]);
    }

    public function destroyProduct(Request $request, int $productId): JsonResponse
    {
        $product = DB::table('products')->where('id', $productId)->whereNull('deleted_at')->first();
        if (!$product) {
            return response()->json(['success' => false, 'message' => 'Produk tidak ditemukan.'], 404);
        }

        $umkm = DB::table('umkms')->where('id', $product->umkm_id)->whereNull('deleted_at')->first();
        $user = $request->user();
        $isOwner = $umkm && (int) $umkm->owner_id === (int) $user->id;
        $isAdminInScope = $umkm
            && $this->scopeService->userHasPermission($user->id, 'umkm.verify')
            && $this->scopeService->canAccessVillage($user->id, (int) $umkm->village_id);
        if (!$isOwner && !$isAdminInScope) {
            return response()->json(['success' => false, 'message' => 'Akses ditolak.'], 403);
        }

        DB::table('products')->where('id', $productId)->update([
            'availability_status' => 'archived',
            'deleted_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Produk berhasil diarsipkan.']);
    }

    private function productRowsQuery()
    {
        $primaryImages = DB::table('product_images')
            ->select('product_id')
            ->selectRaw('MIN(path) as image')
            ->where('is_primary', true)
            ->groupBy('product_id');

        return DB::table('products')
            ->leftJoinSub($primaryImages, 'primary_images', function ($join) {
                $join->on('products.id', '=', 'primary_images.product_id');
            })
            ->select('products.*', 'primary_images.image');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $umkm = DB::table('umkms')->where('id', $id)->whereNull('deleted_at')->first();

        if (!$umkm) {
            return response()->json(['success' => false, 'message' => 'UMKM tidak ditemukan.'], 404);
        }

        if (!$this->scopeService->canAccessVillage($user->id, (int) $umkm->village_id)) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        DB::transaction(function () use ($id, $user, $umkm, $request) {
            $now = now();
            DB::table('umkms')->where('id', $id)->update([
                'status' => 'archived',
                'deleted_at' => $now,
                'updated_at' => $now,
            ]);

            $this->scopeService->logAudit(
                (int) $user->id,
                'umkm.archived',
                'umkms',
                $id,
                (array) $umkm,
                ['status' => 'archived', 'deleted_at' => (string) $now],
                $request->ip(),
                $request->userAgent()
            );
        });

        return response()->json(['success' => true, 'message' => 'UMKM berhasil diarsipkan.']);
    }

    private function notifyVillageAdminsOfSubmission(int $villageId, int $umkmId, string $name): void
    {
        $userIds = DB::table('user_roles')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->join('user_village_assignments', 'user_roles.user_id', '=', 'user_village_assignments.user_id')
            ->join('users', 'users.id', '=', 'user_roles.user_id')
            ->where('roles.name', 'village_admin')
            ->where('user_village_assignments.village_id', $villageId)
            ->where('users.is_active', true)
            ->whereNull('users.deleted_at')
            ->distinct()
            ->pluck('user_roles.user_id');

        $now = now();
        foreach ($userIds as $userId) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'type' => 'umkm_submitted',
                'notifiable_type' => \App\Models\User::class,
                'notifiable_id' => (int) $userId,
                'data' => json_encode([
                    'title' => 'Pengajuan UMKM baru',
                    'message' => sprintf('UMKM "%s" menunggu persetujuan desa.', $name),
                    'link' => '/dashboard/umkm',
                    'umkm_id' => $umkmId,
                ]),
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    private function notifyUmkmOwnerOfReview(?int $ownerId, string $name, string $status, ?string $notes): void
    {
        if ($ownerId === null) {
            return;
        }

        $approved = $status === 'verified';
        $message = $approved
            ? sprintf('UMKM "%s" telah disetujui dan diterbitkan.', $name)
            : sprintf('UMKM "%s" belum disetujui.%s', $name, $notes ? ' Catatan: '.$notes : '');
        $now = now();
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'umkm_reviewed',
            'notifiable_type' => \App\Models\User::class,
            'notifiable_id' => $ownerId,
            'data' => json_encode([
                'title' => $approved ? 'UMKM disetujui' : 'Pengajuan UMKM diperbarui',
                'message' => $message,
                'link' => '/dashboard/umkm',
            ]),
            'read_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}