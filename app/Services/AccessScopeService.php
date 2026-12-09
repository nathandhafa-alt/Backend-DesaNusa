<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class AccessScopeService
{
    public function userHasPermission(int $userId, string $permissionName): bool
    {
        $isSuperAdmin = DB::table('user_roles')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('user_roles.user_id', $userId)
            ->where('roles.name', 'super_admin')
            ->exists();
        if ($isSuperAdmin) {
            return true;
        }

        return DB::table('user_roles')
            ->join('role_permissions', 'user_roles.role_id', '=', 'role_permissions.role_id')
            ->join('permissions', 'role_permissions.permission_id', '=', 'permissions.id')
            ->where('user_roles.user_id', $userId)
            ->where('permissions.name', $permissionName)
            ->exists();
    }

    public function getAllowedVillageIds(int $userId): ?array
    {
        $isSuperAdmin = DB::table('user_roles')
            ->join('roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('user_roles.user_id', $userId)
            ->where('roles.name', 'super_admin')
            ->exists();
        if ($isSuperAdmin) {
            return null;
        }

        $assignments = DB::table('user_village_assignments')
            ->where('user_id', $userId)
            ->get();

        foreach ($assignments as $a) {
            if ($a->scope_type === 'global') {
                return null;
            }
        }

        $villageIds = [];

        foreach ($assignments as $a) {
            if ($a->scope_type === 'village' && $a->village_id) {
                $villageIds[] = (int) $a->village_id;
            } elseif ($a->scope_type === 'district' && $a->scope_id) {
                $ids = DB::table('villages')
                    ->where('district_id', $a->scope_id)
                    ->pluck('id')
                    ->all();
                $villageIds = array_merge($villageIds, $ids);
            } elseif ($a->scope_type === 'regency' && $a->scope_id) {
                $ids = DB::table('villages')
                    ->join('districts', 'villages.district_id', '=', 'districts.id')
                    ->where('districts.regency_id', $a->scope_id)
                    ->pluck('villages.id')
                    ->all();
                $villageIds = array_merge($villageIds, $ids);
            } elseif ($a->scope_type === 'province' && $a->scope_id) {
                $ids = DB::table('villages')
                    ->join('districts', 'villages.district_id', '=', 'districts.id')
                    ->join('regencies', 'districts.regency_id', '=', 'regencies.id')
                    ->where('regencies.province_id', $a->scope_id)
                    ->pluck('villages.id')
                    ->all();
                $villageIds = array_merge($villageIds, $ids);
            }
        }

        return array_values(array_unique(array_map('intval', $villageIds)));
    }

    public function canAccessVillage(int $userId, int $villageId): bool
    {
        $allowed = $this->getAllowedVillageIds($userId);
        if ($allowed === null) {
            return true;
        }

        return in_array($villageId, $allowed, true);
    }

    public function logAudit(
        ?int $userId,
        string $action,
        ?string $auditableType = null,
        ?int $auditableId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): void {
        DB::table('audit_logs')->insert([
            'user_id' => $userId,
            'action' => $action,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'old_values' => $oldValues ? json_encode($oldValues) : null,
            'new_values' => $newValues ? json_encode($newValues) : null,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'created_at' => now(),
        ]);
    }
}