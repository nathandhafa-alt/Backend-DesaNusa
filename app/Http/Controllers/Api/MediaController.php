<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    public function show(string $directory, string $filename): StreamedResponse|JsonResponse|Response
    {
        if (!in_array($directory, ['tourism', 'villages', 'potentials', 'umkm', 'products', 'news', 'opportunities'], true)
            || !preg_match('/\A[a-f0-9-]+\.jpg\z/i', $filename)) {
            return response()->json(['success' => false, 'message' => 'Foto tidak ditemukan.'], 404);
        }

        $path = $directory.'/'.$filename;
        $storage = Storage::disk(config('filesystems.media_disk', 'public'));
        if ($storage->exists($path)) {
            return $storage->response($path, headers: [
                'Cache-Control' => 'public, max-age=31536000, immutable',
            ]);
        }

        $storedContents = DB::table('media_files')->where('path', $path)->value('content');
        if (!is_string($storedContents)) {
            return response()->json(['success' => false, 'message' => 'Foto tidak ditemukan.'], 404);
        }
        $contents = base64_decode($storedContents, true);
        if ($contents === false) {
            return response()->json(['success' => false, 'message' => 'Foto tidak ditemukan.'], 404);
        }

        return response($contents, 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
