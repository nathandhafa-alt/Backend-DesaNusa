<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class RegionAndUserSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        DB::table('provinces')->updateOrInsert(
            ['code' => '33'],
            [
                'name' => 'Jawa Tengah',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
        $provId = DB::table('provinces')->where('code', '33')->value('id');

        DB::table('regencies')->updateOrInsert(
            ['code' => '3304'],
            [
                'province_id' => $provId,
                'name' => 'Kabupaten Banjarnegara',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
        $regId = DB::table('regencies')->where('code', '3304')->value('id');

        DB::table('districts')->updateOrInsert(
            ['code' => '3304090'],
            [
                'regency_id' => $regId,
                'name' => 'Kecamatan Batur',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
        $distId = DB::table('districts')->where('code', '3304090')->value('id');

        DB::table('villages')->updateOrInsert(
            ['code' => '3304090006'],
            [
                'district_id' => $distId,
                'name' => 'Desa Dieng Kulon',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );
        $villageId = DB::table('villages')->where('code', '3304090006')->value('id');

        DB::table('village_profiles')->updateOrInsert(
            ['village_id' => $villageId],
            [
                'history' => 'Profil awal Desa Dieng Kulon untuk pengujian platform DESANUSA.',
                'vision' => 'Mewujudkan desa wisata dan ekonomi lokal yang berkelanjutan.',
                'mission' => 'Mengoptimalkan potensi pertanian, wisata, dan UMKM desa.',
                'status' => 'published',
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $users = [
            [
                'name' => 'Super Admin',
                'email' => 'superadmin@desanusa.id',
                'role' => 'super_admin',
                'scope_type' => 'global',
                'scope_id' => null,
                'village_id' => null,
            ],
            [
                'name' => 'Admin Provinsi Jateng',
                'email' => 'provinsi@desanusa.id',
                'role' => 'province_admin',
                'scope_type' => 'province',
                'scope_id' => $provId,
                'village_id' => null,
            ],
            [
                'name' => 'Admin Kab. Banjarnegara',
                'email' => 'kabupaten@desanusa.id',
                'role' => 'regency_admin',
                'scope_type' => 'regency',
                'scope_id' => $regId,
                'village_id' => null,
            ],
            [
                'name' => 'Admin Kec. Batur',
                'email' => 'kecamatan@desanusa.id',
                'role' => 'district_admin',
                'scope_type' => 'district',
                'scope_id' => $distId,
                'village_id' => null,
            ],
            [
                'name' => 'Admin Desa Dieng Kulon',
                'email' => 'admindesa@desanusa.id',
                'role' => 'village_admin',
                'scope_type' => 'village',
                'scope_id' => $villageId,
                'village_id' => $villageId,
            ],
            [
                'name' => 'Pemilik UMKM Demo',
                'email' => 'umkm@desanusa.id',
                'role' => 'umkm_owner',
                'scope_type' => 'village',
                'scope_id' => $villageId,
                'village_id' => $villageId,
            ],
            [
                'name' => 'Mitra Investor Demo',
                'email' => 'mitra@desanusa.id',
                'role' => 'investor_partner',
                'scope_type' => 'global',
                'scope_id' => null,
                'village_id' => null,
            ],
            [
                'name' => 'Wisatawan Demo',
                'email' => 'wisatawan@desanusa.id',
                'role' => 'tourist',
                'scope_type' => 'global',
                'scope_id' => null,
                'village_id' => null,
            ],
        ];

        $roleIds = DB::table('roles')->pluck('id', 'name');

        foreach ($users as $u) {
            DB::table('users')->updateOrInsert(
                ['email' => $u['email']],
                [
                    'name' => $u['name'],
                    'password' => Hash::make('password123'),
                    'phone' => '081234567890',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );

            $userId = DB::table('users')->where('email', $u['email'])->value('id');

            if (isset($roleIds[$u['role']])) {
                DB::table('user_roles')->updateOrInsert(
                    ['user_id' => $userId, 'role_id' => $roleIds[$u['role']]],
                    ['created_at' => $now, 'updated_at' => $now]
                );
            }

            DB::table('user_village_assignments')->updateOrInsert(
                ['user_id' => $userId, 'scope_type' => $u['scope_type']],
                [
                    'village_id' => $u['village_id'],
                    'scope_id' => $u['scope_id'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }
}