<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Akses yang dicabut berlaku pada permintaan berikutnya: token dihapus dan permintaan ditolak. */
class EnsureUserActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user !== null && $user->isRevoked()) {
            $user->tokens()->delete();

            return response()->json(['message' => 'Akses akun ini telah dicabut.'], 401);
        }

        return $next($request);
    }
}
