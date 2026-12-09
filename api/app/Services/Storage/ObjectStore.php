<?php

namespace App\Services\Storage;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Penyimpanan objek privat di balik satu antarmuka. Bawaan memakai disk lokal (sandbox);
 * mengganti OBJECT_STORAGE_DISK ke disk s3/R2 tidak mengubah pemanggil.
 * Berkas tidak pernah publik: dibaca lewat tautan bertanda tangan berumur pendek.
 */
class ObjectStore
{
    public function disk(): string
    {
        return (string) config('bengkelpro.storage_disk');
    }

    public function putUpload(UploadedFile $file, string $dir): string
    {
        $key = trim($dir, '/').'/'.Str::uuid().'.'.($file->guessExtension() ?: 'bin');
        Storage::disk($this->disk())->put($key, $file->get());

        return $key;
    }

    public function putBytes(string $bytes, string $dir, string $ext): string
    {
        $key = trim($dir, '/').'/'.Str::uuid().'.'.$ext;
        Storage::disk($this->disk())->put($key, $bytes);

        return $key;
    }

    public function delete(?string $key): void
    {
        if ($key !== null && $key !== '') {
            Storage::disk($this->disk())->delete($key);
        }
    }

    public function exists(string $key): bool
    {
        return Storage::disk($this->disk())->exists($key);
    }

    public function read(string $key): string
    {
        return (string) Storage::disk($this->disk())->get($key);
    }

    /** Tautan sementara (bertanda tangan) untuk membaca satu berkas. */
    public function url(?string $key): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }

        return URL::temporarySignedRoute('files.show', now()->addMinutes((int) config('bengkelpro.file_url_minutes')), ['path' => $key]);
    }
}
