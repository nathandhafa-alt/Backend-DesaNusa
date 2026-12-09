<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_analytics_include_all_villages_without_global_assignment(): void
    {
        $this->seed();
        $superAdmin = User::where('email', 'superadmin@desanusa.id')->firstOrFail();
        DB::table('user_village_assignments')->where('user_id', $superAdmin->id)->delete();
        $archivedVillageId = DB::table('villages')->value('id');
        DB::table('villages')->where('id', $archivedVillageId)->update(['deleted_at' => now()]);
        $expectedVillageCount = DB::table('villages')->count();
        $activeVillageCount = DB::table('villages')->whereNull('deleted_at')->count();
        $this->assertSame($activeVillageCount + 1, $expectedVillageCount);

        Sanctum::actingAs($superAdmin);

        $this->getJson('/api/admin/analytics')
            ->assertOk()
            ->assertJsonPath('data.villages_count', $expectedVillageCount)
            ->assertJsonPath('data.scope_village_ids', null);
    }
}
