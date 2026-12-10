<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private function categories(): array
    {
        return [
            ['name' => 'Kuliner', 'slug' => 'kuliner'],
            ['name' => 'Makanan Olahan', 'slug' => 'makanan-olahan'],
            ['name' => 'Minuman', 'slug' => 'minuman'],
            ['name' => 'Kerajinan', 'slug' => 'kerajinan'],
            ['name' => 'Pertanian', 'slug' => 'pertanian'],
            ['name' => 'Peternakan', 'slug' => 'peternakan'],
            ['name' => 'Perikanan', 'slug' => 'perikanan'],
            ['name' => 'Perdagangan', 'slug' => 'perdagangan'],
            ['name' => 'Jasa', 'slug' => 'jasa'],
            ['name' => 'Lainnya', 'slug' => 'lainnya'],
        ];
    }

    public function up(): void
    {
        $now = now();
        $categories = array_map(
            fn (array $category) => [...$category, 'created_at' => $now, 'updated_at' => $now],
            $this->categories()
        );

        DB::table('umkm_categories')->upsert($categories, ['slug'], ['name', 'updated_at']);
    }

    public function down(): void
    {
        DB::table('umkm_categories')
            ->whereIn('slug', array_column($this->categories(), 'slug'))
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('umkms')
                    ->whereColumn('umkms.umkm_category_id', 'umkm_categories.id');
            })
            ->delete();
    }
};
