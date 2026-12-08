<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CentralJavaVillageSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('seeders/data/central_java_villages.json');
        $dataset = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $districtIds = DB::table('districts')->pluck('id', 'code')->all();
        $now = now();
        $records = [];

        foreach ($dataset['villages'] as $village) {
            $districtId = $districtIds[$village['district_code']] ?? null;
            if ($districtId === null) {
                throw new RuntimeException(
                    "Kecamatan {$village['district_code']} untuk desa {$village['code']} tidak ditemukan."
                );
            }

            $records[] = [
                'district_id' => $districtId,
                'code' => $village['code'],
                'name' => $village['name'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ];
        }

        DB::transaction(function () use ($records) {
            foreach (array_chunk($records, 500) as $chunk) {
                DB::table('villages')->upsert(
                    $chunk,
                    ['code'],
                    ['district_id', 'name', 'updated_at']
                );
            }
        });

        $this->command?->info(count($records).' desa/kelurahan Jawa Tengah berhasil disinkronkan.');
    }
}
