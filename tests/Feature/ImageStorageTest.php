<?php

namespace Tests\Feature;

use App\Services\ImageStorage;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ImageStorageTest extends TestCase
{
    public function test_production_upload_requires_a_persistent_media_root_on_the_public_disk(): void
    {
        config([
            'app.env' => 'production',
            'filesystems.media_disk' => 'public',
            'filesystems.media_root' => null,
        ]);
        Storage::fake('public');

        try {
            app(ImageStorage::class)->storeJpegDataUrl('data:image/jpeg;base64,ZmFrZQ==', 'villages');
            $this->fail('Production media storage should reject an unmounted local disk.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('belum persisten', $exception->getMessage());
        }
    }
}
