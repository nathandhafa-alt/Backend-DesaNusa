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

class ComplaintAndNewsController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly ImageStorage $imageStorage,
        private readonly NotificationService $notificationService
    ) {
    }

    public function storeComplaint(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'village_id' => ['required', 'integer', 'exists:villages,id'],
            'complaint_category_id' => ['nullable', 'integer', 'exists:complaint_categories,id'],
            'reporter_name' => ['required_without:user', 'nullable', 'string', 'max:255'],
            'reporter_contact' => ['nullable', 'string', 'max:50'],
            'type' => ['nullable', Rule::in(['complaint', 'aspiration', 'facility_issue', 'environment_issue'])],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'location_details' => ['nullable', 'string'],
        ]);

        $user = $request->user('sanctum');
        $now = now();
        $reportNumber = 'ADU-'.date('Ymd').'-'.Str::upper(Str::random(5));

        $id = DB::transaction(function () use ($validated, $user, $reportNumber, $now) {
            $cId = DB::table('complaints')->insertGetId([
                'report_number' => $reportNumber,
                'village_id' => $validated['village_id'],
                'complaint_category_id' => $validated['complaint_category_id'] ?? null,
                'reporter_id' => $user?->id,
                'reporter_name' => $validated['reporter_name'] ?? $user?->name ?? 'Pelapor Publik',
                'reporter_contact' => $validated['reporter_contact'] ?? $user?->phone,
                'type' => $validated['type'] ?? 'complaint',
                'title' => $validated['title'],
                'description' => $validated['description'],
                'location_details' => $validated['location_details'] ?? null,
                'status' => 'submitted',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('complaint_status_histories')->insert([
                'complaint_id' => $cId,
                'changed_by' => $user?->id,
                'from_status' => null,
                'to_status' => 'submitted',
                'notes' => 'Laporan diterima sistem.',
                'created_at' => $now,
            ]);

            return $cId;
        });

        $this->notificationService->notifyVillageAdmins(
            (int) $validated['village_id'],
            $user?->id,
            'complaint_submitted',
            'Pengaduan baru diterima',
            sprintf('Pengaduan "%s" memerlukan tindak lanjut.', $validated['title'])
        );

        return response()->json([
            'success' => true,
            'message' => 'Laporan berhasil dikirim. Simpan nomor laporan untuk pelacakan.',
            'data' => DB::table('complaints')->find($id),
        ], 201);
    }

    public function trackComplaint(string $reportNumber): JsonResponse
    {
        $complaint = DB::table('complaints')
            ->join('villages', 'complaints.village_id', '=', 'villages.id')
            ->where('complaints.report_number', $reportNumber)
            ->select('complaints.report_number', 'complaints.title', 'complaints.type', 'complaints.status', 'complaints.created_at', 'villages.name as village_name')
            ->first();

        if (!$complaint) {
            return response()->json(['success' => false, 'message' => 'Nomor laporan tidak ditemukan.'], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Status laporan ditemukan.',
            'data' => $complaint,
        ]);
    }

    public function complaints(Request $request): JsonResponse
    {
        $user = $request->user();
        $allowed = $this->scopeService->getAllowedVillageIds($user->id);

        $query = DB::table('complaints')
            ->join('villages', 'complaints.village_id', '=', 'villages.id')
            ->whereNull('complaints.deleted_at')
            ->select('complaints.*', 'villages.name as village_name');

        if ($allowed !== null) {
            $query->whereIn('complaints.village_id', $allowed);
        }

        if ($request->filled('status')) {
            $query->where('complaints.status', $request->query('status'));
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar pengaduan.',
            'data' => $query->orderByDesc('complaints.id')->get(),
        ]);
    }

    public function updateComplaintStatus(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $complaint = DB::table('complaints')->where('id', $id)->whereNull('deleted_at')->first();

        if (!$complaint) {
            return response()->json(['success' => false, 'message' => 'Pengaduan tidak ditemukan.'], 404);
        }

        if (!$this->scopeService->canAccessVillage($user->id, (int) $complaint->village_id)) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in(['under_review', 'verified', 'in_progress', 'resolved', 'rejected'])],
            'response' => ['nullable', 'string'],
        ]);

        $now = now();
        DB::transaction(function () use ($id, $complaint, $user, $validated, $now) {
            DB::table('complaints')->where('id', $id)->update([
                'status' => $validated['status'],
                'assigned_to' => $user->id,
                'updated_at' => $now,
            ]);

            DB::table('complaint_status_histories')->insert([
                'complaint_id' => $id,
                'changed_by' => $user->id,
                'from_status' => $complaint->status,
                'to_status' => $validated['status'],
                'notes' => $validated['response'] ?? null,
                'created_at' => $now,
            ]);

            if (!empty($validated['response'])) {
                DB::table('complaint_responses')->insert([
                    'complaint_id' => $id,
                    'responder_id' => $user->id,
                    'response' => $validated['response'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });

        $this->notificationService->notifyUser(
            $complaint->reporter_id ? (int) $complaint->reporter_id : null,
            'complaint_status_updated',
            'Status pengaduan diperbarui',
            sprintf('Pengaduan "%s" kini berstatus %s.', $complaint->title, str_replace('_', ' ', $validated['status'])),
            '/dashboard/notifikasi'
        );

        return response()->json([
            'success' => true,
            'message' => 'Status pengaduan diperbarui.',
            'data' => DB::table('complaints')->find($id),
        ]);
    }

    public function newsIndex(Request $request): JsonResponse
    {
        $query = DB::table('news')
            ->join('villages', 'news.village_id', '=', 'villages.id')
            ->whereNull('news.deleted_at')
            ->select('news.*', 'villages.name as village_name');

        if (!$request->boolean('all_status')) {
            $query->where('news.status', 'published');
        } elseif (!$request->user()) {
            return response()->json(['success' => false, 'message' => 'Autentikasi diperlukan.'], 401);
        } else {
            $allowed = $this->scopeService->getAllowedVillageIds($request->user()->id);
            if ($allowed !== null) {
                $query->whereIn('news.village_id', $allowed);
            }
        }

        if ($request->filled('village_id')) {
            $query->where('news.village_id', (int) $request->query('village_id'));
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar berita desa.',
            'data' => $query->orderByDesc('news.id')->get(),
        ]);
    }

    public function storeNews(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'village_id' => ['required', 'integer', 'exists:villages,id'],
            'title' => ['required', 'string', 'max:255'],
            'summary' => ['nullable', 'string'],
            'content' => ['required', 'string'],
            'image' => ['required', 'string', 'max:8000000', 'regex:/^data:image\/jpeg;base64,[A-Za-z0-9+\/]+={0,2}$/'],
            'status' => ['nullable', Rule::in(['draft', 'review', 'published', 'archived'])],
        ]);

        if (!$this->scopeService->canAccessVillage($user->id, (int) $validated['village_id'])) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        $now = now();
        $status = $this->scopeService->userHasPermission($user->id, 'regions.manage')
            ? ($validated['status'] ?? 'draft')
            : 'review';
        $imagePath = $this->imageStorage->storeJpegDataUrl($validated['image'], 'news');
        $id = DB::table('news')->insertGetId([
            'village_id' => $validated['village_id'],
            'author_id' => $user->id,
            'title' => $validated['title'],
            'slug' => (Str::slug($validated['title']) ?: 'berita').'-'.Str::lower(Str::random(6)),
            'summary' => $validated['summary'] ?? null,
            'content' => $validated['content'],
            'image' => $imagePath,
            'status' => $status,
            'published_at' => $status === 'published' ? $now : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (in_array($status, ['draft', 'review'], true)) {
            $this->notificationService->notifyContentReviewers(
                (int) $validated['village_id'],
                (int) $user->id,
                'Berita desa',
                $validated['title']
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Berita berhasil ditambahkan.',
            'data' => DB::table('news')->find($id),
        ], 201);
    }

    public function updateNews(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $existing = DB::table('news')->where('id', $id)->whereNull('deleted_at')->first();

        if (!$existing) {
            return response()->json(['success' => false, 'message' => 'Berita tidak ditemukan.'], 404);
        }

        if (!$this->scopeService->canAccessVillage($user->id, (int) $existing->village_id)) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'summary' => ['nullable', 'string'],
            'content' => ['sometimes', 'required', 'string'],
            'image' => ['sometimes', 'required', 'string', 'max:8000000', 'regex:/^data:image\/jpeg;base64,[A-Za-z0-9+\/]+={0,2}$/'],
            'status' => ['sometimes', Rule::in(['draft', 'review', 'published', 'archived'])],
        ]);

        if (isset($validated['image'])) {
            $validated['image'] = $this->imageStorage->storeJpegDataUrl($validated['image'], 'news');
        }
        $now = now();
        $payload = array_merge($validated, ['updated_at' => $now]);
        if (!$this->scopeService->userHasPermission($user->id, 'regions.manage')) {
            $payload['status'] = 'review';
            $payload['published_at'] = null;
        }
        if (($payload['status'] ?? null) === 'published' && !$existing->published_at) {
            $payload['published_at'] = $now;
        }

        DB::table('news')->where('id', $id)->update($payload);

        if (in_array($payload['status'] ?? $existing->status, ['draft', 'review'], true)
            && $existing->status !== ($payload['status'] ?? $existing->status)) {
            $this->notificationService->notifyContentReviewers(
                (int) $existing->village_id,
                (int) $user->id,
                'Berita desa',
                $payload['title'] ?? $existing->title
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Berita berhasil diperbarui.',
            'data' => DB::table('news')->find($id),
        ]);
    }

    public function destroyNews(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $existing = DB::table('news')->where('id', $id)->whereNull('deleted_at')->first();

        if (!$existing) {
            return response()->json(['success' => false, 'message' => 'Berita tidak ditemukan.'], 404);
        }

        if (!$this->scopeService->canAccessVillage($user->id, (int) $existing->village_id)) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        DB::table('news')->where('id', $id)->update([
            'status' => 'archived',
            'deleted_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['success' => true, 'message' => 'Berita berhasil diarsipkan.']);
    }
}