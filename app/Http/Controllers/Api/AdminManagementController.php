<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AccessScopeService;
use App\Services\ImageStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminManagementController extends Controller
{
    public function __construct(
        private readonly AccessScopeService $scopeService,
        private readonly ImageStorage $imageStorage
    )
    {
    }

    public function contentSubmissions(Request $request): JsonResponse
    {
        $actorId = (int) $request->user()->id;
        $isSuperAdmin = $this->isSuperAdmin($actorId);
        $allowedVillageIds = $this->scopeService->getAllowedVillageIds($actorId);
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
            if ($type === 'destinasi' && !$isSuperAdmin) {
                continue;
            }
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

        if ($isSuperAdmin) {
            $villageRequests = DB::table('village_registration_requests as requests')
                ->leftJoin('users', 'users.id', '=', 'requests.user_id')
                ->join('provinces', 'provinces.id', '=', 'requests.province_id')
                ->join('regencies', 'regencies.id', '=', 'requests.regency_id')
                ->join('districts', 'districts.id', '=', 'requests.district_id')
                ->where('requests.status', 'pending')
                ->select(
                    'requests.*',
                    DB::raw('COALESCE(requests.requester_name, users.name) as requester_name_display'),
                    DB::raw('COALESCE(requests.requester_email, users.email) as requester_email_display'),
                    'provinces.name as province_name',
                    'regencies.name as regency_name',
                    'districts.name as district_name'
                )
                ->orderByDesc('requests.created_at')
                ->get();

            foreach ($villageRequests as $villageRequest) {
                $requestContent = (array) $villageRequest;
                $requestContent['requester_name'] = $villageRequest->requester_name_display;
                $requestContent['requester_email'] = $villageRequest->requester_email_display;
                $submissions[] = [
                    'id' => (string) $villageRequest->id,
                    'type' => 'pendaftaran_desa',
                    'title' => (string) $villageRequest->village_name,
                    'village_name' => (string) $villageRequest->village_name,
                    'village_id' => (int) ($villageRequest->village_id ?? 0),
                    'status' => (string) $villageRequest->status,
                    'created_at' => $villageRequest->created_at,
                    'content' => $requestContent,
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
        if ($type === 'pendaftaran_desa') {
            return $this->reviewVillageRegistrationRequest($request, $id);
        }
        if ($type === 'destinasi' && !$this->isSuperAdmin((int) $request->user()->id)) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Super Admin yang dapat menyetujui destinasi wisata.',
            ], 403);
        }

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

    public function storeVillageRegistrationRequest(Request $request): JsonResponse
    {
        $request->merge([
            'requester_email' => strtolower(trim((string) $request->input('requester_email'))),
        ]);
        $validated = $request->validate([
            'village_id' => ['required', 'integer', 'exists:villages,id'],
            'requester_name' => ['required', 'string', 'max:255'],
            'requester_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'requester_phone' => ['nullable', 'string', 'max:30'],
            'representative_position' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:2000'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'maps_url' => ['required', 'url', 'max:2048'],
        ]);

        if (!$this->isGoogleMapsUrl($validated['maps_url'])) {
            return response()->json([
                'success' => false,
                'message' => 'Gunakan tautan lokasi dari Google Maps.',
                'errors' => ['maps_url' => ['Tautan Google Maps wajib diisi dengan URL yang valid.']],
            ], 422);
        }
        $mapCoordinates = $this->googleMapsCoordinates($validated['maps_url']);
        if ($mapCoordinates
            && (abs($mapCoordinates['latitude'] - (float) $validated['latitude']) > 0.0001
                || abs($mapCoordinates['longitude'] - (float) $validated['longitude']) > 0.0001)) {
            return response()->json([
                'success' => false,
                'message' => 'Koordinat harus sesuai dengan pin pada tautan Google Maps.',
                'errors' => ['maps_url' => ['Tautan dan koordinat lokasi tidak cocok.']],
            ], 422);
        }

        $village = DB::table('villages')
            ->join('districts', 'villages.district_id', '=', 'districts.id')
            ->join('regencies', 'districts.regency_id', '=', 'regencies.id')
            ->join('provinces', 'regencies.province_id', '=', 'provinces.id')
            ->where('villages.id', $validated['village_id'])
            ->where('provinces.name', 'Jawa Tengah')
            ->where('villages.is_active', true)
            ->whereNull('villages.deleted_at')
            ->select(
                'villages.id',
                'villages.code',
                'villages.name',
                'villages.district_id',
                'districts.regency_id',
                'regencies.province_id'
            )
            ->first();

        if (!$village) {
            return response()->json([
                'success' => false,
                'message' => 'Desa tidak ditemukan atau sudah tidak aktif.',
            ], 404);
        }

        $now = now();
        try {
            $requestId = DB::transaction(function () use ($validated, $village, $now) {
                $lockedVillage = DB::table('villages')
                    ->where('id', $village->id)
                    ->lockForUpdate()
                    ->first();
                if (!$lockedVillage || !$lockedVillage->is_active || $lockedVillage->deleted_at) {
                    throw new \DomainException('Desa tidak ditemukan atau sudah tidak aktif.');
                }
                if ($this->villageHasAdmin((int) $lockedVillage->id)) {
                    throw new \DomainException('Desa ini sudah memiliki akun admin.');
                }
                if (DB::table('village_registration_requests')
                    ->where('village_id', $lockedVillage->id)
                    ->where('status', 'pending')
                    ->exists()) {
                    throw new \DomainException('Pengajuan untuk desa ini sedang menunggu persetujuan.');
                }
                if (DB::table('village_registration_requests')
                    ->where('requester_email', $validated['requester_email'])
                    ->where('status', 'pending')
                    ->exists()) {
                    throw new \DomainException('Email ini sudah digunakan pada pengajuan lain yang masih menunggu.');
                }

                $id = DB::table('village_registration_requests')->insertGetId([
                'user_id' => null,
                'province_id' => $village->province_id,
                'regency_id' => $village->regency_id,
                'district_id' => $village->district_id,
                'village_id' => $village->id,
                'village_code' => $village->code,
                'village_name' => $village->name,
                'requester_name' => trim($validated['requester_name']),
                'requester_email' => strtolower(trim($validated['requester_email'])),
                'requester_phone' => $validated['requester_phone'] ?? null,
                'representative_position' => trim($validated['representative_position']),
                'address' => trim($validated['address']),
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
                'maps_url' => trim($validated['maps_url']),
                'contact_phone' => $validated['requester_phone'] ?? null,
                'contact_email' => strtolower(trim($validated['requester_email'])),
                'status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

                $superAdminIds = DB::table('user_roles')
                    ->join('roles', 'user_roles.role_id', '=', 'roles.id')
                    ->join('users', 'users.id', '=', 'user_roles.user_id')
                    ->where('roles.name', 'super_admin')
                    ->where('users.is_active', true)
                    ->pluck('users.id');

                foreach ($superAdminIds as $adminId) {
                    DB::table('notifications')->insert([
                        'id' => (string) Str::uuid(),
                        'type' => 'village_registration_request',
                        'notifiable_type' => \App\Models\User::class,
                        'notifiable_id' => $adminId,
                        'data' => json_encode([
                            'title' => 'Pengajuan akun desa baru',
                            'message' => $village->name.' mengajukan akun admin desa.',
                            'link' => '/dashboard/persetujuan-konten',
                        ]),
                        'read_at' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                return $id;
            });
        } catch (\DomainException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan berhasil dikirim. Super Admin akan memeriksa data dan menghubungi perwakilan desa.',
            'data' => [
                'id' => $requestId,
                'village_name' => $village->name,
                'status' => 'pending',
            ],
        ], 201);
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

        return preg_match('/(^|\.)google\.(com|co\.[a-z]{2})$/', $host) === 1
            && str_starts_with($path, '/maps');
    }

    private function googleMapsCoordinates(string $url): ?array
    {
        $candidates = [];
        if (preg_match('/@(-?\d{1,2}(?:\.\d+)?),\s*(-?\d{1,3}(?:\.\d+)?)/', $url, $match)
            || preg_match('/!3d(-?\d{1,2}(?:\.\d+)?)!4d(-?\d{1,3}(?:\.\d+)?)/', $url, $match)) {
            $candidates[] = $match[1].','.$match[2];
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        foreach (['q', 'query', 'll', 'center'] as $key) {
            if (isset($query[$key]) && is_string($query[$key])) {
                $candidates[] = $query[$key];
            }
        }

        foreach ($candidates as $candidate) {
            if (!preg_match('/(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)/', $candidate, $match)) {
                continue;
            }
            $latitude = (float) $match[1];
            $longitude = (float) $match[2];
            if (abs($latitude) <= 90 && abs($longitude) <= 180) {
                return ['latitude' => $latitude, 'longitude' => $longitude];
            }
        }

        return null;
    }

    private function reviewVillageRegistrationRequest(Request $request, int $id): JsonResponse
    {
        if (!$this->isSuperAdmin((int) $request->user()->id)) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya Super Admin yang dapat menyetujui pendaftaran desa.',
            ], 403);
        }

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'notes' => ['required_if:decision,reject', 'nullable', 'string', 'max:2000'],
        ]);
        $registration = DB::table('village_registration_requests')
            ->where('id', $id)
            ->where('status', 'pending')
            ->first();
        if (!$registration) {
            return response()->json([
                'success' => false,
                'message' => 'Pengajuan desa tidak ditemukan atau sudah ditinjau.',
            ], 404);
        }

        $now = now();
        if ($validated['decision'] === 'reject') {
            DB::table('village_registration_requests')->where('id', $id)->update([
                'status' => 'rejected',
                'reviewed_by' => $request->user()->id,
                'review_notes' => $validated['notes'] ?? null,
                'updated_at' => $now,
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Pengajuan desa ditolak.',
                'data' => DB::table('village_registration_requests')->find($id),
            ]);
        }

        try {
            $temporaryPassword = null;
            $villageId = DB::transaction(function () use (
                $registration,
                $request,
                $id,
                $now,
                &$temporaryPassword
            ) {
                $isPublicRequest = !empty($registration->village_id)
                    && !empty($registration->requester_email);
                $accountUserId = $registration->user_id ? (int) $registration->user_id : null;

                if ($isPublicRequest) {
                    $village = DB::table('villages')
                        ->where('id', $registration->village_id)
                        ->lockForUpdate()
                        ->first();
                    if (!$village
                        || $village->code !== $registration->village_code
                        || (int) $village->district_id !== (int) $registration->district_id) {
                        throw new \DomainException('Data desa pada pengajuan sudah tidak cocok dengan daftar wilayah.');
                    }
                    if ($this->villageHasAdmin((int) $village->id)) {
                        throw new \DomainException('Desa sudah terhubung dengan akun admin lain.');
                    }
                    if (DB::table('users')->where('email', $registration->requester_email)->exists()) {
                        throw new \DomainException('Email pengaju sudah digunakan akun lain. Minta perwakilan mengajukan dengan email berbeda.');
                    }

                    $temporaryPassword = Str::random(20);
                    $accountUserId = DB::table('users')->insertGetId([
                        'name' => $registration->requester_name,
                        'email' => $registration->requester_email,
                        'phone' => $registration->requester_phone,
                        'password' => Hash::make($temporaryPassword),
                        'must_change_password' => true,
                        'is_active' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $villageAdminRoleId = DB::table('roles')
                        ->where('name', 'village_admin')
                        ->value('id');
                    DB::table('user_roles')->insert([
                        'user_id' => $accountUserId,
                        'role_id' => $villageAdminRoleId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);

                    $villageId = (int) $village->id;
                    DB::table('villages')->where('id', $villageId)->update([
                        'is_active' => true,
                        'deleted_at' => null,
                        'updated_at' => $now,
                    ]);
                } else {
                    if (!$accountUserId) {
                        throw new \DomainException('Pengajuan lama tidak memiliki akun pengaju yang valid.');
                    }

                    $village = DB::table('villages')->where('code', $registration->village_code)->first();
                    if ($village) {
                        if ((int) $village->district_id !== (int) $registration->district_id
                            || mb_strtolower(trim($village->name)) !== mb_strtolower(trim($registration->village_name))) {
                            throw new \DomainException('Data desa tidak cocok dengan kode dan kecamatan pada master wilayah.');
                        }
                        if ($this->villageHasAdmin((int) $village->id)) {
                            throw new \DomainException('Desa sudah terhubung dengan akun admin lain.');
                        }
                        $villageId = (int) $village->id;
                        DB::table('villages')->where('id', $villageId)->update([
                            'is_active' => true,
                            'deleted_at' => null,
                            'updated_at' => $now,
                        ]);
                    } else {
                        $villageId = DB::table('villages')->insertGetId([
                            'district_id' => $registration->district_id,
                            'code' => $registration->village_code,
                            'name' => $registration->village_name,
                            'is_active' => true,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }

                if (!DB::table('user_village_assignments')
                    ->where('user_id', $accountUserId)
                    ->where('village_id', $villageId)
                    ->exists()) {
                    DB::table('user_village_assignments')->insert([
                        'user_id' => $accountUserId,
                        'village_id' => $villageId,
                        'scope_type' => 'village',
                        'scope_id' => $villageId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                DB::table('village_profiles')
                    ->where('village_id', $villageId)
                    ->where('status', 'published')
                    ->whereNull('deleted_at')
                    ->update(['status' => 'archived', 'updated_at' => $now]);

                $profile = DB::table('village_profiles')
                    ->where('village_id', $villageId)
                    ->where('status', 'draft')
                    ->whereNull('deleted_at')
                    ->latest('id')
                    ->first();
                $profileFields = [
                    'village_name' => $registration->village_name,
                    'history' => $registration->history ?? null,
                    'vision' => $registration->vision ?? null,
                    'mission' => $registration->mission ?? null,
                    'area_hectares' => $registration->area_hectares ?? null,
                    'population_count' => $registration->population_count ?? null,
                    'hamlet_count' => $registration->hamlet_count ?? null,
                    'address' => $registration->address,
                    'latitude' => $registration->latitude,
                    'longitude' => $registration->longitude,
                    'contact_phone' => $registration->contact_phone ?? $registration->requester_phone,
                    'contact_email' => $registration->contact_email ?? $registration->requester_email,
                    'status' => 'draft',
                    'updated_at' => $now,
                ];
                if ($profile) {
                    DB::table('village_profiles')->where('id', $profile->id)->update($profileFields);
                } else {
                    DB::table('village_profiles')->insert(array_merge($profileFields, [
                        'village_id' => $villageId,
                        'created_at' => $now,
                    ]));
                }

                DB::table('village_registration_requests')->where('id', $id)->update([
                    'status' => 'approved',
                    'reviewed_by' => $request->user()->id,
                    'village_id' => $villageId,
                    'review_notes' => null,
                    'updated_at' => $now,
                ]);
                $this->scopeService->logAudit(
                    (int) $request->user()->id,
                    'village.registration.approved',
                    'villages',
                    $villageId,
                    null,
                    ['request_id' => $id, 'admin_user_id' => $accountUserId],
                    $request->ip(),
                    $request->userAgent()
                );

                return $villageId;
            });
        } catch (\DomainException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'Desa disetujui dan akun pengaju telah terhubung. Admin desa dapat melengkapi serta menerbitkan profil.',
            'data' => [
                'request' => DB::table('village_registration_requests')->find($id),
                'village_id' => $villageId,
                ...($temporaryPassword ? [
                    'account' => [
                        'email' => $registration->requester_email,
                        'temporary_password' => $temporaryPassword,
                    ],
                ] : []),
            ],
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

        $villagesCount = $applyScope(DB::table('villages'), 'id')->count();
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
            ->selectRaw("COALESCE(MAX(CASE WHEN status = 'draft' THEN id END), MAX(CASE WHEN status = 'published' THEN id END), MAX(CASE WHEN status = 'archived' THEN id END)) as profile_id")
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
                'village_profiles.maps_url',
                'village_profiles.image',
                'village_profiles.contact_phone',
                'village_profiles.contact_email',
                'village_profiles.latitude',
                'village_profiles.longitude',
                'districts.name as district_name',
                'regencies.id as regency_id',
                'regencies.name as regency_name',
                'provinces.id as province_id',
                'provinces.name as province_name'
            )
            ->addSelect(DB::raw("EXISTS (
                SELECT 1
                FROM user_village_assignments connected_assignments
                JOIN users connected_users ON connected_users.id = connected_assignments.user_id
                JOIN user_roles connected_user_roles ON connected_user_roles.user_id = connected_users.id
                JOIN roles connected_roles ON connected_roles.id = connected_user_roles.role_id
                WHERE connected_assignments.village_id = villages.id
                  AND connected_roles.name = 'village_admin'
                  AND connected_users.is_active = 1
            ) as is_connected"));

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

        if ($isVillageAdmin && !$isSuperAdmin) {
            $assignedVillages = DB::table('user_village_assignments')
                ->where('user_id', $actor->id)
                ->where('scope_type', 'village')
                ->whereNotNull('village_id')
                ->distinct()
                ->pluck('village_id');
            if ($assignedVillages->count() !== 1) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akun Admin Desa harus terhubung ke tepat satu desa sebelum membuat staf.',
                ], 422);
            }

            $assignedVillageId = (int) $assignedVillages->first();
            if (($request->filled('village_id') && (int) $request->input('village_id') !== $assignedVillageId)
                || ($request->filled('scope_id') && (int) $request->input('scope_id') !== $assignedVillageId)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Staf hanya dapat dibuat untuk desa akun Admin Desa.',
                ], 403);
            }
            $request->merge([
                'scope_type' => 'village',
                'scope_id' => $assignedVillageId,
                'village_id' => $assignedVillageId,
            ]);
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
            if ($validated['role'] === 'village_admin') {
                $hasActiveAdmin = DB::table('user_village_assignments')
                    ->join('users', 'users.id', '=', 'user_village_assignments.user_id')
                    ->join('user_roles', 'user_roles.user_id', '=', 'users.id')
                    ->join('roles', 'roles.id', '=', 'user_roles.role_id')
                    ->where('user_village_assignments.village_id', (int) $scopeId)
                    ->where('roles.name', 'village_admin')
                    ->where('users.is_active', true)
                    ->whereNull('users.deleted_at')
                    ->exists();
                if ($hasActiveAdmin) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Desa ini sudah memiliki akun Admin Desa aktif.',
                    ], 409);
                }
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
                'must_change_password' => $validated['role'] === 'village_admin',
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
            'image' => ['required', 'string', 'max:1500000', 'regex:/^data:image\/jpeg;base64,[A-Za-z0-9+\/]+={0,2}$/'],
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
            'maps_url' => ['required', 'string', 'url', 'max:2048'],
            'contact_phone' => ['nullable', 'string', 'max:30'],
            'contact_email' => ['required', 'email', 'max:255'],
            'admin_email' => ['prohibited'],
            'admin_password' => ['prohibited'],
        ]);

        if (!$this->isGoogleMapsUrl($validated['maps_url'])) {
            throw ValidationException::withMessages([
                'maps_url' => ['Masukkan tautan lokasi Google Maps yang valid.'],
            ]);
        }
        $mapCoordinates = $this->googleMapsCoordinates($validated['maps_url']);
        if ($mapCoordinates
            && (abs($mapCoordinates['latitude'] - (float) $validated['latitude']) > 0.0001
                || abs($mapCoordinates['longitude'] - (float) $validated['longitude']) > 0.0001)) {
            throw ValidationException::withMessages([
                'maps_url' => ['Koordinat harus sesuai dengan pin pada tautan Google Maps.'],
            ]);
        }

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
        $imagePath = $this->imageStorage->storeJpegDataUrl($validated['image'], 'villages');
        $id = DB::transaction(function () use ($validated, $now, $imagePath) {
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
                'image' => $imagePath,
                'history' => $validated['history'] ?? null,
                'vision' => $validated['vision'] ?? null,
                'mission' => $validated['mission'] ?? null,
                'area_hectares' => $validated['area_hectares'],
                'population_count' => $validated['population_count'],
                'hamlet_count' => $validated['hamlet_count'],
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'address' => $validated['address'],
                'maps_url' => $validated['maps_url'],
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
            'image' => ['sometimes', 'required', 'string', 'max:1500000', 'regex:/^data:image\/jpeg;base64,[A-Za-z0-9+\/]+={0,2}$/'],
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
            'maps_url' => ['sometimes', 'required', 'string', 'url', 'max:2048'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'contact_email' => ['sometimes', 'required', 'email', 'max:255'],
            'admin_email' => ['prohibited'],
            'admin_password' => ['prohibited'],
        ]);

        if (isset($validated['maps_url']) && !$this->isGoogleMapsUrl($validated['maps_url'])) {
            throw ValidationException::withMessages([
                'maps_url' => ['Masukkan tautan lokasi Google Maps yang valid.'],
            ]);
        }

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

        $profile = DB::table('village_profiles')
            ->where('village_id', $id)
            ->whereNull('deleted_at')
            ->orderByRaw("CASE WHEN status = 'draft' THEN 0 WHEN status = 'published' THEN 1 ELSE 2 END")
            ->orderByDesc('id')
            ->first();
        if (empty($validated['image'] ?? null)) {
            if (empty($profile->image ?? null)) {
                throw ValidationException::withMessages([
                    'image' => ['Foto desa wajib diunggah sebelum menyimpan data desa.'],
                ]);
            }
            $validated['image'] = $profile->image;
        } else {
            $validated['image'] = $this->imageStorage->storeJpegDataUrl($validated['image'], 'villages');
        }

        $villageFields = array_intersect_key($validated, array_flip(['name', 'is_active', 'district_id']));
        $profileFields = array_diff_key(
            $validated,
            array_flip([
                'name',
                'is_active',
                'district_id',
                'province_id',
                'regency_id',
            ])
        );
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

    private function isVillageAdmin(int $userId): bool
    {
        return DB::table('user_roles')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('user_roles.user_id', $userId)
            ->where('roles.name', 'village_admin')
            ->exists();
    }

    private function villageHasAdmin(int $villageId): bool
    {
        return DB::table('user_village_assignments')
            ->join('users', 'users.id', '=', 'user_village_assignments.user_id')
            ->join('user_roles', 'user_roles.user_id', '=', 'users.id')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_village_assignments.village_id', $villageId)
            ->where('roles.name', 'village_admin')
            ->where('users.is_active', true)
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