<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use Closure;
use Database\Seeders\DemoSeeder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Demo publik: aksi akun dimatikan untuk bengkel contoh yang dipakai bersama dan untuk jalur tanpa masuk.
 * Bengkel yang didaftarkan pengunjung sendiri boleh mengelola stafnya.
 */
class BlockInDemo
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('bengkelpro.demo')) {
            $organization = $request->user()?->organization_id;
            $shared = $organization === null || Organization::whereKey($organization)->where('slug', DemoSeeder::SLUG)->exists();
            abort_if($shared, 403, 'Dimatikan di mode demo untuk bengkel contoh.');
        }

        return $next($request);
    }
}
