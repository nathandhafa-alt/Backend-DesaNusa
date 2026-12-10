<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class NotificationService
{
    public function __construct(private readonly AccessScopeService $scopeService)
    {
    }

    public function notifyContentReviewers(int $villageId, int $actorId, string $contentType, string $contentTitle): void
    {
        $reviewerIds = DB::table('users')
            ->join('user_roles', 'users.id', '=', 'user_roles.user_id')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->join('role_permissions', 'roles.id', '=', 'role_permissions.role_id')
            ->join('permissions', 'role_permissions.permission_id', '=', 'permissions.id')
            ->where('permissions.name', 'content.review')
            ->where('users.is_active', true)
            ->whereNull('users.deleted_at')
            ->distinct()
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($userId) => $userId !== $actorId
                && $this->scopeService->canAccessVillage($userId, $villageId))
            ->values()
            ->all();

        if ($reviewerIds === []) {
            return;
        }

        $villageName = DB::table('villages')->where('id', $villageId)->value('name') ?? 'Desa';
        $this->store(
            $reviewerIds,
            'content_submission',
            'Konten menunggu persetujuan',
            sprintf('%s "%s" dari %s menunggu ditinjau.', $contentType, $contentTitle, $villageName),
            '/dashboard/persetujuan-konten'
        );
    }

    public function notifyVillageAdmins(
        int $villageId,
        ?int $actorId,
        string $type,
        string $title,
        string $message,
        string $link = '/dashboard/notifikasi'
    ): void {
        $userIds = DB::table('users')
            ->join('user_roles', 'users.id', '=', 'user_roles.user_id')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->join('user_village_assignments', 'users.id', '=', 'user_village_assignments.user_id')
            ->where('roles.name', 'village_admin')
            ->where('user_village_assignments.village_id', $villageId)
            ->where('users.is_active', true)
            ->whereNull('users.deleted_at')
            ->when($actorId !== null, fn ($query) => $query->where('users.id', '!=', $actorId))
            ->distinct()
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->store($userIds, $type, $title, $message, $link);
    }

    public function notifySuperAdmins(
        ?int $actorId,
        string $type,
        string $title,
        string $message,
        string $link = '/dashboard/notifikasi'
    ): void {
        $userIds = DB::table('users')
            ->join('user_roles', 'users.id', '=', 'user_roles.user_id')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('roles.name', 'super_admin')
            ->where('users.is_active', true)
            ->whereNull('users.deleted_at')
            ->when($actorId !== null, fn ($query) => $query->where('users.id', '!=', $actorId))
            ->distinct()
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->store($userIds, $type, $title, $message, $link);
    }

    public function notifyUser(?int $userId, string $type, string $title, string $message, string $link): void
    {
        if ($userId === null) {
            return;
        }

        $this->store([$userId], $type, $title, $message, $link);
    }

    private function store(array $userIds, string $type, string $title, string $message, string $link): void
    {
        if ($userIds === []) {
            return;
        }

        $now = now();
        $data = json_encode([
            'title' => $title,
            'message' => $message,
            'link' => $link,
        ]);

        DB::table('notifications')->insert(array_map(
            fn ($userId) => [
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'type' => $type,
                'notifiable_type' => User::class,
                'notifiable_id' => $userId,
                'data' => $data,
                'read_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            array_values(array_unique($userIds))
        ));
    }
}
