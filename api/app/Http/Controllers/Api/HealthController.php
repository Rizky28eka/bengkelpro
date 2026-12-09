<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Publik: hanya status keseluruhan. Rinci (untuk pemilik): status tiap komponen dan waktunya,
 * tanpa string koneksi, kata sandi, atau nama host.
 */
class HealthController extends Controller
{
    /** @response array{status: 'ok'|'degraded'|'down', checked_at: string} */
    public function show(): JsonResponse
    {
        $checks = $this->checks();

        return response()->json(['status' => $this->overall($checks), 'checked_at' => now()->toIso8601String()], $this->overall($checks) === 'down' ? 503 : 200);
    }

    /** @response array{status: 'ok'|'degraded'|'down', checked_at: string, components: array<int, array{name: string, critical: bool, status: 'ok'|'down', ms: int}>} */
    public function details(): JsonResponse
    {
        Gate::authorize('settings.manage');
        $checks = $this->checks();

        return response()->json([
            'status' => $this->overall($checks), 'checked_at' => now()->toIso8601String(),
            'components' => array_map(fn (array $c) => ['name' => $c['name'], 'critical' => $c['critical'], 'status' => $c['ok'] ? 'ok' : 'down', 'ms' => $c['ms']], $checks),
        ]);
    }

    /** @return list<array{name: string, critical: bool, ok: bool, ms: int}> */
    private function checks(): array
    {
        return [
            $this->probe('Basis data', true, fn () => DB::select('select 1') !== []),
            $this->probe('Penyimpanan berkas', true, fn () => Storage::disk((string) config('bengkelpro.storage_disk'))->exists('.')),
            $this->probe('Cache', false, function () {
                Cache::put('health', 1, 5);

                return Cache::get('health') === 1;
            }),
            $this->probe('Antrean', false, fn () => DB::table('jobs')->count() < 1000), // tumpukan besar = antrean macet
        ];
    }

    /** @return array{name: string, critical: bool, ok: bool, ms: int} */
    private function probe(string $name, bool $critical, callable $fn): array
    {
        $start = microtime(true);
        try {
            $ok = (bool) $fn();
        } catch (Throwable) {
            $ok = false; // detail galat tidak dibocorkan
        }

        return ['name' => $name, 'critical' => $critical, 'ok' => $ok, 'ms' => (int) round((microtime(true) - $start) * 1000)];
    }

    /** @param list<array{critical: bool, ok: bool}> $checks */
    private function overall(array $checks): string
    {
        if (collect($checks)->contains(fn ($c) => $c['critical'] && ! $c['ok'])) {
            return 'down';
        }

        return collect($checks)->contains(fn ($c) => ! $c['ok']) ? 'degraded' : 'ok';
    }
}
