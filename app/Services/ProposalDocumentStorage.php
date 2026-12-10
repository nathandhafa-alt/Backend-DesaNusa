<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class ProposalDocumentStorage
{
    public function store(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = 'proposal-documents/'.Str::uuid().'.'.$extension;
        $disk = config('filesystems.media_disk', 'public');
        $contents = $file->getContent();

        if (
            config('app.env') === 'production'
            && $disk === 'public'
            && ! config('filesystems.media_root')
        ) {
            DB::table('media_files')->insert([
                'path' => $path,
                'content' => base64_encode($contents),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $disk = 'database';
        } elseif (! Storage::disk($disk)->put($path, $contents)) {
            throw new RuntimeException('Dokumen proposal tidak dapat disimpan.');
        }

        return [
            'disk' => $disk,
            'path' => $path,
            'file_name' => basename(str_replace('\\', '/', $file->getClientOriginalName())),
            'file_size' => $file->getSize(),
        ];
    }

    public function read(string $disk, string $path): ?string
    {
        if ($disk === 'database') {
            $encoded = DB::table('media_files')->where('path', $path)->value('content');
            if (! is_string($encoded)) {
                return null;
            }

            $contents = base64_decode($encoded, true);

            return $contents === false ? null : $contents;
        }

        $storage = Storage::disk($disk);

        return $storage->exists($path) ? $storage->get($path) : null;
    }
}
