<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CentralJavaLegacyVillageCleanupSeeder extends Seeder
{
    private const DUPLICATES = [
        '3304090006' => '3304162008',
        '3313120004' => '3313072005',
        '3307090001' => '3307132003',
        '3308100008' => '3308022008',
        '3308100003' => '3308022010',
        '3309050009' => '3309012006',
        '3310150011' => '3310172011',
        '3320130002' => '3320102001',
        '3322130005' => '3322182004',
    ];

    private const VILLAGE_FOREIGN_KEYS = [
        'announcements',
        'complaints',
        'events',
        'investment_opportunities',
        'news',
        'partnership_projects',
        'tourism_destinations',
        'tourism_events',
        'umkms',
        'user_village_assignments',
        'village_registration_requests',
        'village_facilities',
        'village_potentials',
        'village_profiles',
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::DUPLICATES as $oldCode => $canonicalCode) {
                $oldVillage = DB::table('villages')->where('code', $oldCode)->first();
                if (!$oldVillage) {
                    continue;
                }

                $canonicalVillage = DB::table('villages')->where('code', $canonicalCode)->first();
                if (!$canonicalVillage) {
                    throw new RuntimeException("Desa resmi dengan kode {$canonicalCode} tidak ditemukan.");
                }

                foreach (self::VILLAGE_FOREIGN_KEYS as $table) {
                    if (!DB::getSchemaBuilder()->hasColumn($table, 'village_id')) {
                        continue;
                    }
                    DB::table($table)
                        ->where('village_id', $oldVillage->id)
                        ->update(['village_id' => $canonicalVillage->id]);
                }

                DB::table('villages')->where('id', $oldVillage->id)->update([
                    'is_active' => false,
                    'deleted_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $invalidVillage = DB::table('villages')->where('code', '097827192')->first();
            if ($invalidVillage) {
                DB::table('village_profiles')
                    ->where('village_id', $invalidVillage->id)
                    ->whereNull('deleted_at')
                    ->update(['status' => 'archived', 'deleted_at' => now(), 'updated_at' => now()]);
                DB::table('villages')->where('id', $invalidVillage->id)->update([
                    'is_active' => false,
                    'deleted_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $this->command?->info('Data desa contoh ganda telah dipindahkan ke kode resmi dan diarsipkan.');
    }
}
