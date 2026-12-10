<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccessScopeService;
use App\Services\ImageStorage;
use App\Services\NotificationService;
use App\Services\ProposalDocumentStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;

class InvestmentPartnershipController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly NotificationService $notificationService,
        private readonly ImageStorage $imageStorage,
        private readonly ProposalDocumentStorage $documentStorage
    ) {}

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

        if (! $request->boolean('all_status')) {
            $query->whereIn('investment_opportunities.status', ['published', 'closed']);
        } elseif (! $request->user()) {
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

        if (! $this->scopeService->canAccessVillage($user->id, (int) $validated['village_id'])) {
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

        if (! $existing) {
            return response()->json(['success' => false, 'message' => 'Peluang tidak ditemukan.'], 404);
        }

        if (! $this->scopeService->canAccessVillage($user->id, (int) $existing->village_id)) {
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

        if (! $this->scopeService->userHasPermission($user->id, 'regions.manage')) {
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

        if (! $existing) {
            return response()->json(['success' => false, 'message' => 'Peluang tidak ditemukan.'], 404);
        }

        if (! $this->scopeService->canAccessVillage($user->id, (int) $existing->village_id)) {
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

        if (! $opportunity) {
            return response()->json(['success' => false, 'message' => 'Peluang tidak tersedia.'], 404);
        }

        $validated = $request->validate([
            'organization_name' => ['nullable', 'string', 'max:255'],
            'proposal_title' => ['required', 'string', 'max:255'],
            'contact_phone' => ['required', 'string', 'max:30', 'regex:/^\+?(?=(?:\D*\d){8,15}\D*$)[0-9\s().-]{8,30}$/'],
            'description' => ['nullable', 'string'],
            'support_form' => ['nullable', 'string'],
            'support_file' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:5120'],
            'execution_plan' => ['nullable', 'string'],
            'financing_plan' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        $now = now();

        $supportFile = $request->file('support_file');
        $submissionId = DB::transaction(function () use ($user, $opportunityId, $validated, $supportFile, $now) {
            $partner = DB::table('partners')->where('user_id', $user->id)->first();
            if (! $partner) {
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

            if ($supportFile) {
                $document = $this->documentStorage->store($supportFile);
                DB::table('proposal_documents')->insert([
                    'investment_submission_id' => $subId,
                    'uploaded_by' => $user->id,
                    'title' => 'Dokumen pendukung',
                    'disk' => $document['disk'],
                    'path' => $document['path'],
                    'file_name' => $document['file_name'],
                    'file_size' => $document['file_size'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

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
                'investment_opportunities.status as opportunity_status',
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

        $submissions = $query->orderByDesc('investment_submissions.id')->get();
        $documents = DB::table('proposal_documents')
            ->whereIn('investment_submission_id', $submissions->pluck('id'))
            ->orderBy('id')
            ->get()
            ->groupBy('investment_submission_id');

        $submissions->each(function ($submission) use ($documents) {
            $submission->documents = ($documents->get($submission->id) ?? collect())
                ->map(fn ($document) => [
                    'id' => (string) $document->id,
                    'file_name' => $document->file_name,
                    'file_size' => (int) $document->file_size,
                ])
                ->values();
        });

        return response()->json([
            'success' => true,
            'message' => 'Daftar pengajuan proposal kemitraan.',
            'data' => $submissions,
        ]);
    }

    public function showProposalDocument(Request $request, int $submissionId, int $documentId): Response|JsonResponse
    {
        $submission = DB::table('investment_submissions')
            ->join('investment_opportunities', 'investment_submissions.investment_opportunity_id', '=', 'investment_opportunities.id')
            ->join('partners', 'investment_submissions.partner_id', '=', 'partners.id')
            ->where('investment_submissions.id', $submissionId)
            ->whereNull('investment_submissions.deleted_at')
            ->select('investment_opportunities.village_id', 'partners.user_id as partner_user_id')
            ->first();

        if (! $submission) {
            return response()->json(['success' => false, 'message' => 'Proposal tidak ditemukan.'], 404);
        }

        $isOwner = (int) $submission->partner_user_id === (int) $request->user()->id;
        $isAuthorizedAdmin = $this->scopeService->userHasPermission($request->user()->id, 'proposals.manage')
            && $this->scopeService->canAccessVillage($request->user()->id, (int) $submission->village_id);
        if (! $isOwner && ! $isAuthorizedAdmin) {
            return response()->json(['success' => false, 'message' => 'Anda tidak memiliki akses ke dokumen proposal ini.'], 403);
        }

        $document = DB::table('proposal_documents')
            ->where('id', $documentId)
            ->where('investment_submission_id', $submissionId)
            ->first();
        if (! $document || ! preg_match('/\Aproposal-documents\/[a-f0-9-]+\.(pdf|doc|docx)\z/i', $document->path)) {
            return response()->json(['success' => false, 'message' => 'Dokumen proposal tidak ditemukan.'], 404);
        }

        $contents = $this->documentStorage->read($document->disk, $document->path);
        if ($contents === null) {
            return response()->json(['success' => false, 'message' => 'File dokumen tidak tersedia.'], 404);
        }

        $extension = strtolower(pathinfo($document->path, PATHINFO_EXTENSION));
        $contentType = match ($extension) {
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        };
        $disposition = $extension === 'pdf' ? 'inline' : 'attachment';
        $fileName = basename(str_replace('\\', '/', $document->file_name));
        $fallbackName = Str::ascii($fileName) ?: 'dokumen.'.$extension;

        return response($contents, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => HeaderUtils::makeDisposition($disposition, $fileName, $fallbackName),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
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

        if (! $submission) {
            return response()->json(['success' => false, 'message' => 'Pengajuan tidak ditemukan.'], 404);
        }

        if (! $this->scopeService->canAccessVillage($user->id, (int) $submission->village_id)) {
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

    public function closeAcceptedOpportunity(Request $request, int $submissionId): JsonResponse
    {
        $user = $request->user();
        $submission = DB::table('investment_submissions')
            ->join('investment_opportunities', 'investment_submissions.investment_opportunity_id', '=', 'investment_opportunities.id')
            ->where('investment_submissions.id', $submissionId)
            ->whereNull('investment_submissions.deleted_at')
            ->whereNull('investment_opportunities.deleted_at')
            ->select(
                'investment_submissions.status as submission_status',
                'investment_opportunities.id as opportunity_id',
                'investment_opportunities.village_id',
                'investment_opportunities.status as opportunity_status'
            )
            ->first();

        if (! $submission) {
            return response()->json(['success' => false, 'message' => 'Proposal tidak ditemukan.'], 404);
        }

        if (! $this->scopeService->canAccessVillage($user->id, (int) $submission->village_id)) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        if ($submission->submission_status !== 'accepted') {
            return response()->json([
                'success' => false,
                'message' => 'Peluang hanya dapat ditutup setelah proposal disetujui.',
            ], 422);
        }

        DB::table('investment_opportunities')
            ->where('id', $submission->opportunity_id)
            ->update(['status' => 'closed', 'updated_at' => now()]);

        return response()->json([
            'success' => true,
            'message' => 'Peluang investasi ditutup dan tetap ditampilkan kepada publik.',
            'data' => DB::table('investment_opportunities')->find($submission->opportunity_id),
        ]);
    }

    public function meetings(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = DB::table('partnership_meetings')
            ->join('partnership_conversations', 'partnership_meetings.partnership_conversation_id', '=', 'partnership_conversations.id')
            ->join('investment_submissions', 'partnership_conversations.investment_submission_id', '=', 'investment_submissions.id')
            ->join('investment_opportunities', 'investment_submissions.investment_opportunity_id', '=', 'investment_opportunities.id')
            ->join('villages', 'investment_opportunities.village_id', '=', 'villages.id')
            ->join('partners', 'investment_submissions.partner_id', '=', 'partners.id')
            ->whereNull('investment_submissions.deleted_at')
            ->whereNull('investment_opportunities.deleted_at')
            ->select(
                'partnership_meetings.*',
                'investment_submissions.id as submission_id',
                'investment_submissions.proposal_title',
                'investment_submissions.status as submission_status',
                'investment_opportunities.title as opportunity_title',
                'villages.name as village_name',
                'partners.organization_name',
                DB::raw('COALESCE(investment_submissions.contact_phone, partners.contact_phone) as contact_phone'),
                'partners.user_id as partner_user_id'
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
            'message' => 'Jadwal pertemuan kemitraan.',
            'data' => $query->orderBy('partnership_meetings.scheduled_at')->get(),
        ]);
    }

    public function proposeMeeting(Request $request, int $submissionId): JsonResponse
    {
        $user = $request->user();
        $submission = DB::table('investment_submissions')
            ->join('investment_opportunities', 'investment_submissions.investment_opportunity_id', '=', 'investment_opportunities.id')
            ->join('partners', 'investment_submissions.partner_id', '=', 'partners.id')
            ->where('investment_submissions.id', $submissionId)
            ->whereNull('investment_submissions.deleted_at')
            ->select(
                'investment_submissions.status',
                'investment_opportunities.village_id',
                'partners.user_id as partner_user_id'
            )
            ->first();

        if (! $submission || (int) $submission->partner_user_id !== (int) $user->id) {
            return response()->json(['success' => false, 'message' => 'Proposal tidak ditemukan.'], 404);
        }

        if (in_array($submission->status, ['rejected', 'withdrawn', 'completed'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Jadwal tidak dapat dibuat untuk proposal yang sudah ditutup.',
            ], 422);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'scheduled_at' => ['required', 'date', 'after:now'],
            'location_or_link' => ['nullable', 'string', 'max:500'],
            'agenda' => ['nullable', 'string'],
        ]);

        $meetingId = DB::transaction(function () use ($submissionId, $user, $validated) {
            $conversation = DB::table('partnership_conversations')
                ->where('investment_submission_id', $submissionId)
                ->first();
            if (! $conversation) {
                $conversationId = DB::table('partnership_conversations')->insertGetId([
                    'investment_submission_id' => $submissionId,
                    'subject' => $validated['title'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $conversationId = $conversation->id;
            }

            return DB::table('partnership_meetings')->insertGetId([
                'partnership_conversation_id' => $conversationId,
                'created_by' => $user->id,
                'title' => $validated['title'],
                'scheduled_at' => $validated['scheduled_at'],
                'location_or_link' => $validated['location_or_link'] ?? null,
                'agenda' => $validated['agenda'] ?? null,
                'status' => 'proposed',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $this->notificationService->notifyVillageAdmins(
            (int) $submission->village_id,
            (int) $user->id,
            'partnership_meeting_proposed',
            'Usulan jadwal pertemuan baru',
            sprintf('Investor mengusulkan jadwal "%s".', $validated['title']),
            '/dashboard/pertemuan'
        );

        return response()->json([
            'success' => true,
            'message' => 'Usulan jadwal pertemuan berhasil dikirim.',
            'data' => DB::table('partnership_meetings')->find($meetingId),
        ], 201);
    }

    public function updateMeeting(Request $request, int $meetingId): JsonResponse
    {
        $user = $request->user();
        $meeting = DB::table('partnership_meetings')
            ->join('partnership_conversations', 'partnership_meetings.partnership_conversation_id', '=', 'partnership_conversations.id')
            ->join('investment_submissions', 'partnership_conversations.investment_submission_id', '=', 'investment_submissions.id')
            ->join('investment_opportunities', 'investment_submissions.investment_opportunity_id', '=', 'investment_opportunities.id')
            ->join('partners', 'investment_submissions.partner_id', '=', 'partners.id')
            ->where('partnership_meetings.id', $meetingId)
            ->select(
                'partnership_meetings.*',
                'investment_opportunities.village_id',
                'partners.user_id as partner_user_id'
            )
            ->first();

        if (! $meeting) {
            return response()->json(['success' => false, 'message' => 'Jadwal pertemuan tidak ditemukan.'], 404);
        }

        if (! $this->scopeService->canAccessVillage($user->id, (int) $meeting->village_id)) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in(['confirmed', 'rescheduled', 'completed', 'cancelled'])],
            'scheduled_at' => ['nullable', 'required_if:status,rescheduled', 'date', 'after:now'],
            'location_or_link' => ['sometimes', 'nullable', 'string', 'max:500'],
            'agenda' => ['sometimes', 'nullable', 'string'],
        ]);

        DB::table('partnership_meetings')->where('id', $meetingId)->update(array_merge(
            $validated,
            ['updated_at' => now()]
        ));

        $this->notificationService->notifyUser(
            (int) $meeting->partner_user_id,
            'partnership_meeting_updated',
            'Jadwal pertemuan diperbarui',
            sprintf('Jadwal "%s" berstatus %s.', $meeting->title, str_replace('_', ' ', $validated['status'])),
            '/dashboard/pertemuan'
        );

        return response()->json([
            'success' => true,
            'message' => 'Jadwal pertemuan berhasil diperbarui.',
            'data' => DB::table('partnership_meetings')->find($meetingId),
        ]);
    }

    public function projects(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = DB::table('partnership_projects')
            ->join('partnership_agreements', 'partnership_projects.partnership_agreement_id', '=', 'partnership_agreements.id')
            ->join('investment_submissions', 'partnership_agreements.investment_submission_id', '=', 'investment_submissions.id')
            ->join('investment_opportunities', 'investment_submissions.investment_opportunity_id', '=', 'investment_opportunities.id')
            ->join('villages', 'partnership_projects.village_id', '=', 'villages.id')
            ->join('partners', 'investment_submissions.partner_id', '=', 'partners.id')
            ->whereNull('partnership_projects.deleted_at')
            ->whereNull('partnership_agreements.deleted_at')
            ->whereNull('investment_submissions.deleted_at')
            ->select(
                'partnership_projects.*',
                'partnership_agreements.investment_submission_id as submission_id',
                'partnership_agreements.duration_period',
                'investment_submissions.proposal_title',
                'investment_opportunities.title as opportunity_title',
                'villages.name as village_name',
                'partners.organization_name',
                DB::raw('COALESCE(investment_submissions.contact_phone, partners.contact_phone) as contact_phone'),
                'partners.user_id as partner_user_id'
            );

        if ($this->scopeService->userHasPermission($user->id, 'proposals.manage')) {
            $allowed = $this->scopeService->getAllowedVillageIds($user->id);
            if ($allowed !== null) {
                $query->whereIn('partnership_projects.village_id', $allowed);
            }
        } else {
            $query->where('partners.user_id', $user->id);
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar proyek kemitraan.',
            'data' => $query->orderByDesc('partnership_projects.id')->get(),
        ]);
    }

    public function storeProject(Request $request, int $submissionId): JsonResponse
    {
        $user = $request->user();
        $submission = DB::table('investment_submissions')
            ->join('investment_opportunities', 'investment_submissions.investment_opportunity_id', '=', 'investment_opportunities.id')
            ->where('investment_submissions.id', $submissionId)
            ->whereNull('investment_submissions.deleted_at')
            ->select(
                'investment_submissions.status',
                'investment_opportunities.village_id'
            )
            ->first();

        if (! $submission) {
            return response()->json(['success' => false, 'message' => 'Proposal tidak ditemukan.'], 404);
        }

        if (! $this->scopeService->canAccessVillage($user->id, (int) $submission->village_id)) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        if ($submission->status !== 'accepted') {
            return response()->json([
                'success' => false,
                'message' => 'Proyek hanya dapat dibuat dari proposal yang disetujui.',
            ], 422);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'start_date' => ['nullable', 'date'],
            'target_end_date' => ['nullable', 'date'],
            'duration_period' => ['nullable', 'string', 'max:255'],
        ]);
        if (
            ! empty($validated['start_date'])
            && ! empty($validated['target_end_date'])
            && $validated['target_end_date'] < $validated['start_date']
        ) {
            throw ValidationException::withMessages([
                'target_end_date' => 'Target selesai tidak boleh sebelum tanggal mulai.',
            ]);
        }

        $projectId = DB::transaction(function () use ($submissionId, $submission, $validated) {
            $lockedSubmission = DB::table('investment_submissions')
                ->where('id', $submissionId)
                ->lockForUpdate()
                ->first();
            if (! $lockedSubmission || $lockedSubmission->status !== 'accepted') {
                abort(422, 'Proposal harus disetujui sebelum proyek dibuat.');
            }
            $existingProject = DB::table('partnership_agreements')
                ->join('partnership_projects', 'partnership_agreements.id', '=', 'partnership_projects.partnership_agreement_id')
                ->where('partnership_agreements.investment_submission_id', $submissionId)
                ->whereNull('partnership_agreements.deleted_at')
                ->whereNull('partnership_projects.deleted_at')
                ->exists();
            if ($existingProject) {
                abort(409, 'Proyek untuk proposal ini sudah dibuat.');
            }

            $now = now();
            $agreementId = DB::table('partnership_agreements')->insertGetId([
                'investment_submission_id' => $submissionId,
                'duration_period' => $validated['duration_period'] ?? null,
                'agreed_at' => $now->toDateString(),
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return DB::table('partnership_projects')->insertGetId([
                'partnership_agreement_id' => $agreementId,
                'village_id' => $submission->village_id,
                'title' => $validated['title'],
                'description' => $validated['description'] ?? null,
                'start_date' => $validated['start_date'] ?? null,
                'target_end_date' => $validated['target_end_date'] ?? null,
                'status' => 'planning',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        $partnerUserId = DB::table('partners')
            ->join('investment_submissions', 'partners.id', '=', 'investment_submissions.partner_id')
            ->where('investment_submissions.id', $submissionId)
            ->value('partners.user_id');
        $this->notificationService->notifyUser(
            $partnerUserId ? (int) $partnerUserId : null,
            'partnership_project_created',
            'Proyek kemitraan dibuat',
            sprintf('Proyek "%s" sudah ditambahkan ke kemitraan Anda.', $validated['title']),
            '/dashboard/proyek'
        );

        return response()->json([
            'success' => true,
            'message' => 'Proyek kemitraan berhasil dibuat.',
            'data' => DB::table('partnership_projects')->find($projectId),
        ], 201);
    }

    public function updateProject(Request $request, int $projectId): JsonResponse
    {
        $user = $request->user();
        $project = DB::table('partnership_projects')
            ->join('partnership_agreements', 'partnership_projects.partnership_agreement_id', '=', 'partnership_agreements.id')
            ->where('partnership_projects.id', $projectId)
            ->whereNull('partnership_projects.deleted_at')
            ->whereNull('partnership_agreements.deleted_at')
            ->select(
                'partnership_projects.*',
                'partnership_agreements.investment_submission_id',
                'partnership_projects.village_id'
            )
            ->first();

        if (! $project) {
            return response()->json(['success' => false, 'message' => 'Proyek tidak ditemukan.'], 404);
        }

        if (! $this->scopeService->canAccessVillage($user->id, (int) $project->village_id)) {
            return response()->json(['success' => false, 'message' => 'Scope wilayah tidak sesuai.'], 403);
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'start_date' => ['sometimes', 'nullable', 'date'],
            'target_end_date' => ['sometimes', 'nullable', 'date'],
            'status' => ['sometimes', Rule::in(['planning', 'in_progress', 'on_hold', 'completed', 'cancelled'])],
        ]);
        if ($validated === []) {
            return response()->json(['success' => false, 'message' => 'Tidak ada perubahan proyek.'], 422);
        }
        $startDate = $validated['start_date'] ?? $project->start_date;
        $targetEndDate = $validated['target_end_date'] ?? $project->target_end_date;
        if ($startDate && $targetEndDate && $targetEndDate < $startDate) {
            throw ValidationException::withMessages([
                'target_end_date' => 'Target selesai tidak boleh sebelum tanggal mulai.',
            ]);
        }

        DB::table('partnership_projects')->where('id', $projectId)->update(array_merge(
            $validated,
            ['updated_at' => now()]
        ));

        return response()->json([
            'success' => true,
            'message' => 'Proyek kemitraan berhasil diperbarui.',
            'data' => DB::table('partnership_projects')->find($projectId),
        ]);
    }
}
