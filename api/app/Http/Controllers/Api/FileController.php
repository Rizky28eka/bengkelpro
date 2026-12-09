<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Storage\ObjectStore;
use Symfony\Component\HttpFoundation\Response;

/** Membaca berkas privat lewat tautan bertanda tangan (middleware `signed`); tanpa login. */
class FileController extends Controller
{
    public function show(ObjectStore $store, string $path): Response
    {
        // hanya folder yang memang dibuat aplikasi; tolak penelusuran direktori
        abort_unless(preg_match('#^(inspections|signatures)/\d+/[A-Za-z0-9-]+\.(jpg|jpeg|png|webp)$#', $path) === 1 && $store->exists($path), 404);
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$ext];

        return response($store->read($path), 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
