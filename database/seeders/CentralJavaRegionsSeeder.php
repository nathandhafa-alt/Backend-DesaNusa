<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CentralJavaRegionsSeeder extends Seeder
{
    public function run(): void
    {
        $path = database_path('seeders/data/central_java_regions.json');
        $dataset = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $now = now();

        DB::transaction(function () use ($dataset, $now) {
            DB::table('provinces')->upsert([[
                'code' => $dataset['province_code'],
                'name' => $dataset['province_name'],
                'created_at' => $now,
                'updated_at' => $now,
            ]], ['code'], ['name', 'updated_at']);
            $provinceId = DB::table('provinces')
                ->where('code', $dataset['province_code'])
                ->value('id');

            $regencies = [];
            foreach ($dataset['regencies'] as $regency) {
                $regencies[] = [
                    'province_id' => $provinceId,
                    'code' => $regency['code'],
                    'name' => $regency['name'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($regencies, 500) as $chunk) {
                DB::table('regencies')->upsert($chunk, ['code'], ['province_id', 'name', 'updated_at']);
            }

            $regencyIds = DB::table('regencies')->pluck('id', 'code')->all();
            $districts = [];
            foreach ($dataset['regencies'] as $regency) {
                $regencyId = $regencyIds[$regency['code']] ?? null;
                if ($regencyId === null) {
                    throw new RuntimeException("Kabupaten/kota {$regency['code']} tidak ditemukan.");
                }
                foreach ($regency['districts'] as $district) {
                    $districts[] = [
                        'regency_id' => $regencyId,
                        'code' => $district['code'],
                        'name' => $district['name'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
            foreach (array_chunk($districts, 500) as $chunk) {
                DB::table('districts')->upsert($chunk, ['code'], ['regency_id', 'name', 'updated_at']);
            }
        });

        $this->command?->info(
            count($dataset['regencies']).' kabupaten/kota dan kecamatan Jawa Tengah berhasil disinkronkan.'
        );
    }
}