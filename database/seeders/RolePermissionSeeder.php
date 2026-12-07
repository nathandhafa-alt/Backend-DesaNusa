<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $roles = [
            [
                'name' => 'umkm_owner',
                'label' => 'Pemilik UMKM',
                'description' => 'Mengelola profil usaha dan katalog produk UMKM miliknya',
            ],
            [
                'name' => 'tourist',
                'label' => 'Wisatawan',
                'description' => 'Menjelajahi destinasi wisata dan memberikan ulasan',
            ],
            [
                'name' => 'investor_partner',
                'label' => 'Investor/Mitra',
                'description' => 'Mengajukan minat, proposal, dan kerja sama peluang pengembangan desa',
            ],
            [
                'name' => 'village_staff',
                'label' => 'Staf Desa',
                'description' => 'Membantu pengelolaan modul, verifikasi, dan pengaduan sesuai kewenangan',
            ],
            [
                'name' => 'village_admin',
                'label' => 'Admin Desa',
                'description' => 'Mengelola data operasional, profil desa, potensi, wisata, UMKM, kemitraan, dan konten desa',
            ],
            [
                'name' => 'district_admin',
                'label' => 'Admin Kecamatan',
                'description' => 'Memantau perkembangan dan statistik desa dalam wilayah kecamatan',
            ],
            [
                'name' => 'regency_admin',
                'label' => 'Admin Kabupaten/Kota',
                'description' => 'Memantau perkembangan dan statistik desa dalam wilayah kabupaten/kota',
            ],
            [
                'name' => 'province_admin',
                'label' => 'Admin Provinsi',
                'description' => 'Mengelola konten dalam cakupan provinsi dan meninjau pengajuan desa',
            ],
            [
                'name' => 'super_admin',
                'label' => 'Super Admin',
                'description' => 'Mengelola keseluruhan platform, struktur wilayah, role, permission, dan audit log',
            ],
        ];

        foreach ($roles as $role) {
            DB::table('roles')->updateOrInsert(
                ['name' => $role['name']],
                array_merge($role, [
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
            );
        }

        $permissions = [
            ['name' => 'regions.manage', 'label' => 'Kelola Wilayah', 'module' => 'regions'],
            ['name' => 'users.manage', 'label' => 'Kelola Pengguna', 'module' => 'users'],
            ['name' => 'villages.manage', 'label' => 'Kelola Profil Desa', 'module' => 'villages'],
            ['name' => 'potentials.manage', 'label' => 'Kelola Potensi Desa', 'module' => 'potentials'],
            ['name' => 'tourism.manage', 'label' => 'Kelola Destinasi Wisata', 'module' => 'tourism'],
            ['name' => 'tourism.review', 'label' => 'Ulasan & Moderasi Wisata', 'module' => 'tourism'],
            ['name' => 'umkm.manage_own', 'label' => 'Kelola UMKM & Produk Sendiri', 'module' => 'umkm'],
            ['name' => 'umkm.verify', 'label' => 'Verifikasi UMKM', 'module' => 'umkm'],
            ['name' => 'investments.manage', 'label' => 'Kelola Peluang Investasi', 'module' => 'investments'],
            ['name' => 'proposals.submit', 'label' => 'Ajukan Proposal Kemitraan', 'module' => 'investments'],
            ['name' => 'proposals.manage', 'label' => 'Kelola & Review Proposal', 'module' => 'investments'],
            ['name' => 'complaints.create', 'label' => 'Kirim Pengaduan & Aspirasi', 'module' => 'complaints'],
            ['name' => 'complaints.manage', 'label' => 'Kelola Pengaduan', 'module' => 'complaints'],
            ['name' => 'news.manage', 'label' => 'Kelola Berita & Kegiatan', 'module' => 'news'],
            ['name' => 'content.review', 'label' => 'Tinjau Konten Desa', 'module' => 'content'],
            ['name' => 'analytics.view', 'label' => 'Lihat Analitik', 'module' => 'analytics'],
            ['name' => 'audit_logs.view', 'label' => 'Lihat Audit Log', 'module' => 'system'],
        ];

        foreach ($permissions as $permission) {
            DB::table('permissions')->updateOrInsert(
                ['name' => $permission['name']],
                array_merge($permission, [
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
            );
        }

        $rolePermissionsMap = [
            'super_admin' => DB::table('permissions')->pluck('name')->all(),
            'province_admin' => [
                'analytics.view',
                'villages.manage',
                'potentials.manage',
                'tourism.manage',
                'umkm.verify',
                'investments.manage',
                'news.manage',
                'content.review',
            ],
            'regency_admin' => ['analytics.view'],
            'district_admin' => ['analytics.view'],
            'village_admin' => [
                'villages.manage',
                'potentials.manage',
                'tourism.manage',
                'tourism.review',
                'umkm.verify',
                'investments.manage',
                'proposals.manage',
                'complaints.manage',
                'news.manage',
                'analytics.view',
                'users.manage',
            ],
            'village_staff' => [
                'potentials.manage',
                'tourism.manage',
                'umkm.verify',
                'complaints.manage',
                'news.manage',
                'analytics.view',
            ],
            'umkm_owner' => [
                'umkm.manage_own',
                'complaints.create',
            ],
            'tourist' => [
                'tourism.review',
                'complaints.create',
            ],
            'investor_partner' => [
                'proposals.submit',
                'complaints.create',
            ],
        ];

        $roleIds = DB::table('roles')->pluck('id', 'name');
        $permIds = DB::table('permissions')->pluck('id', 'name');

        foreach ($rolePermissionsMap as $roleName => $permNames) {
            $roleId = $roleIds[$roleName] ?? null;
            if (!$roleId) {
                continue;
            }

            foreach ($permNames as $permName) {
                $permId = $permIds[$permName] ?? null;
                if (!$permId) {
                    continue;
                }

                DB::table('role_permissions')->updateOrInsert(
                    ['role_id' => $roleId, 'permission_id' => $permId],
                    ['created_at' => $now, 'updated_at' => $now]
                );
            }
        }
    }
}