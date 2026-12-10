<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ImageStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_tourism_upload_and_media_reads_use_the_shared_database_without_a_volume(): void
    {
        $this->seed();
        config([
            'app.env' => 'production',
            'filesystems.media_disk' => 'public',
            'filesystems.media_root' => null,
        ]);
        Storage::fake('public');
        $admin = User::where('email', 'superadmin@desanusa.id')->firstOrFail();
        $villageId = (int) DB::table('villages')->value('id');
        Sanctum::actingAs($admin);

        $response = $this->postJson('/api/tourism', [
            'village_id' => $villageId,
            'name' => 'Foto wisata uji',
            'image' => 'data:image/jpeg;base64,ZmFrZQ==',
        ])->assertCreated();
        $path = $response->json('data.image');

        $this->assertDatabaseHas('media_files', [
            'path' => $path,
            'content' => 'ZmFrZQ==',
        ]);
        $this->get('/api/media/'.$path)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertContent('fake');
    }
}
