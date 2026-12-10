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

class InvestmentPartnershipController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly NotificationService $notificationService,
        private readonly ImageStorage $imageStorage
    )
    {
    }

    public function opportunities(Request $request): JsonResponse
    {
        $query = DB::table('investment_opportunities')
            ->join('villages', 'investment_opportunities.village_id', '=', 'villages.id')
            ->leftJoin('investment_categories', 'investment_opportunities.investment_category_id', '=', 'investment_categories.id')
            ->whereNull('investment_opportunities.deleted_at')
            ->select(
                'investment_opportunities.*',
                'villages.name as village_name',
                'investment_categories.name as category_name'
            );

        if (!$request->boolean('all_status')) {
            $query->where('investment_opportunities.status', 'published');
        } elseif (!$request->user()) {
            return response()->json(['success' => false, 'message' => 'Autentikasi diperlukan.'], 401);
        } else {
            $allowed = $this->scopeService->getAllowedVillageIds($request->user()->id);
            if ($allowed !== null) {
                $query->whereIn('investment_opportunities.village_id', $allowed);
            }
        }

        if ($request->filled('village_id')) {
            $query->where('investment_opportunities.village_id', (int) $request->query('village_id'));
        }

        if ($request->filled('search')) {
            $s = '%'.$request->query('search').'%';
            $query->where('investment_opportunities.title', 'like', $s);
        }

        $perPage = min(max((int) $request->query('per_page', 12), 1), 100);
        $paginator = $query->orderByDesc('investment_opportunities.id')->paginate($perPage);

        return response()->json([
            'success' => true,
            'message' => 'Daftar peluang investasi & kemitraan.',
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
            'message' => 'Kategori peluang investasi.',
            'data' => DB::table('investment_categories')->select('id', 'name')->orderBy('name')->get(),
        ]);
    }

    public function storeOpportunity(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'village_id' => ['required', 'integer', 'exists:villages,id'],
            'investment_category_id' => ['nullable', 'integer', 'exists:investment_categories,id'],
            'title' => ['required', 'string', 'max:255'],
            'image' => ['required', 'string', 'max:8000000', 'regex:/^data:image\/jpeg;base64,[A-Za-z0-9+\/]+={0,2}$/'],
            'description' => ['nullable', 'string'],
            'current_condition' => ['nullable', 'string'],
            'potential_summary' => ['nullable', 'string'],
            'needs_summary' => ['nullable', 'string'],
            'cooperation_scheme' => ['nullable', 'string', 'max:255'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0'],
            'location_details' => ['nullable', 'string'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'contact_info' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['draft', 'review', 'published', 'closed', 'archived'])],
        ]);

        if (!$this->scopeService->canAccessVillage($user->id, (int) $validated['village_id'])) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        $now = now();
        $status = $this->scopeService->userHasPermission($user->id, 'regions.manage')
            ? ($validated['status'] ?? 'draft')
            : 'review';
        $imagePath = $this->imageStorage->storeJpegDataUrl($validated['image'], 'opportunities');
        $id = DB::table('investment_opportunities')->insertGetId([
            'village_id' => $validated['village_id'],
            'investment_category_id' => $validated['investment_category_id'] ?? null,
            'title' => $validated['title'],
            'slug' => (Str::slug($validated['title']) ?: 'peluang').'-'.Str::lower(Str::random(6)),
            'image' => $imagePath,
            'description' => $validated['description'] ?? null,
            'current_condition' => $validated['current_condition'] ?? null,
            'potential_summary' => $validated['potential_summary'] ?? null,
            'needs_summary' => $validated['needs_summary'] ?? null,
            'cooperation_scheme' => $validated['cooperation_scheme'] ?? null,
            'estimated_cost' => $validated['estimated_cost'] ?? null,
            'location_details' => $validated['location_details'] ?? null,
            'contact_person' => $validated['contact_person'] ?? null,
            'contact_info' => $validated['contact_info'] ?? null,
            'status' => $status,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (in_array($status, ['draft', 'review'], true)) {
            $this->notificationService->notifyContentReviewers(
                (int) $validated['village_id'],
                (int) $user->id,
                'Peluang investasi',
                $validated['title']
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Peluang investasi berhasil dibuat.',
            'data' => DB::table('investment_opportunities')->find($id),
        ], 201);
    }

    public function updateOpportunity(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $existing = DB::table('investment_opportunities')->where('id', $id)->whereNull('deleted_at')->first();

        if (!$existing) {
            return response()->json(['success' => false, 'message' => 'Peluang tidak ditemukan.'], 404);
        }

        if (!$this->scopeService->canAccessVillage($user->id, (int) $existing->village_id)) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        $validated = $request->validate([
            'investment_category_id' => ['nullable', 'integer', 'exists:investment_categories,id'],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'image' => ['sometimes', 'required', 'string', 'max:8000000', 'regex:/^data:image\/jpeg;base64,[A-Za-z0-9+\/]+={0,2}$/'],
            'description' => ['nullable', 'string'],
            'cooperation_scheme' => ['nullable', 'string', 'max:255'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0'],
            'status' => ['sometimes', Rule::in(['draft', 'review', 'published', 'closed', 'archived'])],
        ]);

        if (!$this->scopeService->userHasPermission($user->id, 'regions.manage')) {
            $validated['status'] = 'review';
        }
        if (isset($validated['image'])) {
            $validated['image'] = $this->imageStorage->storeJpegDataUrl($validated['image'], 'opportunities');
        }
        $status = $validated['status'] ?? $existing->status;
        DB::table('investment_opportunities')->where('id', $id)->update(array_merge($validated, ['updated_at' => now()]));

        if (in_array($status, ['draft', 'review'], true) && $existing->status !== $status) {
            $this->notificationService->notifyContentReviewers(
                (int) $existing->village_id,
                (int) $user->id,
                'Peluang investasi',
                $validated['title'] ?? $existing->title
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Peluang investasi berhasil diperbarui.',
            'data' => DB::table('investment_opportunities')->find($id),
        ]);
    }

    public function archiveOpportunity(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $existing = DB::table('investment_opportunities')->where('id', $id)->whereNull('deleted_at')->first();

        if (!$existing) {
            return response()->json(['success' => false, 'message' => 'Peluang tidak ditemukan.'], 404);
        }

        if (!$this->scopeService->canAccessVillage($user->id, (int) $existing->village_id)) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        $now = now();
        DB::table('investment_opportunities')->where('id', $id)->update([
            'status' => 'archived',
            'deleted_at' => $now,
            'updated_at' => $now,
        ]);

        return response()->json(['success' => true, 'message' => 'Peluang investasi berhasil diarsipkan.']);
    }

    public function submitProposal(Request $request, int $opportunityId): JsonResponse
    {
        $user = $request->user();
        $opportunity = DB::table('investment_opportunities')
            ->join('villages', 'investment_opportunities.village_id', '=', 'villages.id')
            ->where('investment_opportunities.id', $opportunityId)
            ->where('investment_opportunities.status', 'published')
            ->whereNull('investment_opportunities.deleted_at')
            ->select('investment_opportunities.*', 'villages.name as village_name')
            ->first();

        if (!$opportunity) {
            return response()->json(['success' => false, 'message' => 'Peluang tidak tersedia.'], 404);
        }

        $validated = $request->validate([
            'organization_name' => ['nullable', 'string', 'max:255'],
            'proposal_title' => ['required', 'string', 'max:255'],
            'contact_phone' => ['required', 'string', 'max:30', 'regex:/^\+?(?=(?:\D*\d){8,15}\D*$)[0-9\s().-]{8,30}$/'],
            'description' => ['nullable', 'string'],
            'support_form' => ['nullable', 'string'],
            'execution_plan' => ['nullable', 'string'],
            'financing_plan' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        $now = now();

        $submissionId = DB::transaction(function () use ($user, $opportunityId, $validated, $now) {
            $partner = DB::table('partners')->where('user_id', $user->id)->first();
            if (!$partner) {
                $partnerId = DB::table('partners')->insertGetId([
                    'user_id' => $user->id,
                    'organization_name' => $validated['organization_name'] ?? $user->name,
                    'representative_name' => $user->name,
                    'contact_phone' => $user->phone,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                $partnerId = $partner->id;
            }

            $subId = DB::table('investment_submissions')->insertGetId([
                'investment_opportunity_id' => $opportunityId,
                'partner_id' => $partnerId,
                'proposal_title' => $validated['proposal_title'],
                'contact_phone' => trim($validated['contact_phone']),
                'description' => $validated['description'] ?? null,
                'support_form' => $validated['support_form'] ?? null,
                'execution_plan' => $validated['execution_plan'] ?? null,
                'financing_plan' => $validated['financing_plan'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'status' => 'submitted',
                'submitted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('submission_status_histories')->insert([
                'investment_submission_id' => $subId,
                'changed_by' => $user->id,
                'from_status' => null,
                'to_status' => 'submitted',
                'notes' => 'Proposal diajukan oleh mitra.',
                'created_at' => $now,
            ]);

            $convId = DB::table('partnership_conversations')->insertGetId([
                'investment_submission_id' => $subId,
                'subject' => $validated['proposal_title'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('conversation_participants')->insert([
                'partnership_conversation_id' => $convId,
                'user_id' => $user->id,
                'participant_role' => 'partner',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $subId;
        });

        $this->notificationService->notifyVillageAdmins(
            (int) $opportunity->village_id,
            (int) $user->id,
            'partnership_proposal_submitted',
            'Proposal kemitraan baru',
            sprintf('Proposal "%s" memerlukan peninjauan. Investor dapat dihubungi di %s.', $validated['proposal_title'], $validated['contact_phone']),
            '/dashboard/kemitraan'
        );
        $this->notificationService->notifySuperAdmins(
            (int) $user->id,
            'partnership_proposal_submitted',
            'Proposal kemitraan baru',
            sprintf('Proposal "%s" untuk desa %s memerlukan peninjauan.', $validated['proposal_title'], $opportunity->village_name),
            '/dashboard/kemitraan'
        );

        return response()->json([
            'success' => true,
            'message' => 'Proposal kemitraan berhasil diajukan.',
            'data' => DB::table('investment_submissions')->find($submissionId),
        ], 201);
    }

    public function submissions(Request $request): JsonResponse
    {
        $user = $request->user();
        $latestHistoryIds = DB::table('submission_status_histories')
            ->select('investment_submission_id')
            ->selectRaw('MAX(id) as history_id')
            ->groupBy('investment_submission_id');

        $query = DB::table('investment_submissions')
            ->join('investment_opportunities', 'investment_submissions.investment_opportunity_id', '=', 'investment_opportunities.id')
            ->join('villages', 'investment_opportunities.village_id', '=', 'villages.id')
            ->join('partners', 'investment_submissions.partner_id', '=', 'partners.id')
            ->leftJoinSub($latestHistoryIds, 'latest_history_ids', function ($join) {
                $join->on('investment_submissions.id', '=', 'latest_history_ids.investment_submission_id');
            })
            ->leftJoin('submission_status_histories as latest_history', 'latest_history.id', '=', 'latest_history_ids.history_id')
            ->whereNull('investment_submissions.deleted_at')
            ->select(
                'investment_submissions.*',
                'investment_opportunities.title as opportunity_title',
                'investment_opportunities.village_id',
                'villages.name as village_name',
                'partners.organization_name',
                'partners.user_id as partner_user_id',
                DB::raw('COALESCE(investment_submissions.contact_phone, partners.contact_phone) as contact_phone'),
                'latest_history.notes as latest_status_note'
            );

        if ($this->scopeService->userHasPermission($user->id, 'proposals.manage')) {
            $allowed = $this->scopeService->getAllowedVillageIds($user->id);
            if ($allowed !== null) {
                $query->whereIn('investment_opportunities.village_id', $allowed);
            }
        } else {
            $query->where('partners.user_id', $user->id);
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar pengajuan proposal kemitraan.',
            'data' => $query->orderByDesc('investment_submissions.id')->get(),
        ]);
    }

    public function reviewSubmission(Request $request, int $submissionId): JsonResponse
    {
        $user = $request->user();
        $submission = DB::table('investment_submissions')
            ->join('investment_opportunities', 'investment_submissions.investment_opportunity_id', '=', 'investment_opportunities.id')
            ->where('investment_submissions.id', $submissionId)
            ->select('investment_submissions.*', 'investment_opportunities.village_id')
            ->first();

        if (!$submission) {
            return response()->json(['success' => false, 'message' => 'Pengajuan tidak ditemukan.'], 404);
        }

        if (!$this->scopeService->canAccessVillage($user->id, (int) $submission->village_id)) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in([
                'under_review',
                'need_revision',
                'approved_for_discussion',
                'in_negotiation',
                'accepted',
                'rejected',
                'completed',
            ])],
            'notes' => ['nullable', 'required_if:status,completed', 'string'],
        ]);

        $now = now();
        DB::transaction(function () use ($submissionId, $submission, $user, $validated, $now) {
            DB::table('investment_submissions')->where('id', $submissionId)->update([
                'status' => $validated['status'],
                'updated_at' => $now,
            ]);

            DB::table('submission_status_histories')->insert([
                'investment_submission_id' => $submissionId,
                'changed_by' => $user->id,
                'from_status' => $submission->status,
                'to_status' => $validated['status'],
                'notes' => $validated['notes'] ?? null,
                'created_at' => $now,
            ]);
        });

        $partnerUserId = DB::table('partners')
            ->where('id', $submission->partner_id)
            ->value('user_id');
        $this->notificationService->notifyUser(
            $partnerUserId ? (int) $partnerUserId : null,
            'partnership_proposal_reviewed',
            'Status proposal diperbarui',
            sprintf('Proposal "%s" kini berstatus %s.', $submission->proposal_title, str_replace('_', ' ', $validated['status'])),
            '/dashboard/notifikasi'
        );

        return response()->json([
            'success' => true,
            'message' => 'Status pengajuan proposal berhasil diperbarui.',
            'data' => DB::table('investment_submissions')->find($submissionId),
        ]);
    }
}