<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ImageStorage
{
    public function storeJpegDataUrl(string $dataUrl, string $directory): string
    {
        if (!in_array($directory, ['tourism', 'villages', 'potentials', 'umkm', 'products', 'news', 'opportunities'], true)
            || !preg_match('/\Adata:image\/jpeg;base64,([A-Za-z0-9+\/]+={0,2})\z/', $dataUrl, $matches)) {
            throw ValidationException::withMessages([
                'image' => ['Foto harus berupa gambar JPEG yang valid.'],
            ]);
        }

        $contents = base64_decode($matches[1], true);
        if ($contents === false || $contents === '') {
            throw ValidationException::withMessages([
                'image' => ['Data foto tidak valid. Unggah ulang foto tersebut.'],
            ]);
        }

        $disk = config('filesystems.media_disk', 'public');
        $path = $directory.'/'.Str::uuid().'.jpg';
        if (
            config('app.env') === 'production'
            && $disk === 'public'
            && !config('filesystems.media_root')
        ) {
            DB::table('media_files')->insert([
                'path' => $path,
                'content' => base64_encode($contents),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $path;
        }

        if (!Storage::disk($disk)->put($path, $contents)) {
            throw new RuntimeException('Foto tidak dapat disimpan ke penyimpanan publik.');
        }

        return $path;
    }
}
