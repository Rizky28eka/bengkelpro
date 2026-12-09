<?php

namespace Tests\Feature;

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Kontrak API: openapi.json dihasilkan dari kode (Scramble). Tes ini menjaga agar rute, tipe respons,
 * dan isi berkas tetap sesuai kode. Perbandingan isi mengabaikan urutan kolom (berbeda antar basis data)
 * dan alamat server. Cara generate ulang: php artisan scramble:export --path=openapi.json
 */
class OpenApiContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_setiap_rute_api_v1_tercantum_di_spesifikasi(): void
    {
        $rute = collect(app('router')->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
            ->flatMap(fn ($route) => collect($route->methods())
                ->reject(fn ($m) => $m === 'HEAD')
                ->map(fn ($m) => [strtolower($m), $this->normalisasi(substr($route->uri(), strlen('api/')))]))
            ->unique(fn ($op) => implode(' ', $op))
            ->map(fn ($op) => implode(' ', $op))
            ->sort()
            ->values()
            ->all();

        $spesifikasi = $this->spesifikasi();
        $tercantum = [];
        foreach ($spesifikasi['paths'] as $path => $operasi) {
            foreach (array_keys($operasi) as $metode) {
                $tercantum[] = $metode.' '.$this->normalisasi($path);
            }
        }
        sort($tercantum);

        $this->assertNotEmpty($rute);
        $this->assertSame($rute, $tercantum, 'Rute API dan openapi.json tidak sama; jalankan php artisan scramble:export --path=openapi.json');
    }

    /** @return array<string, mixed> */
    public function test_berkas_spesifikasi_sama_dengan_hasil_dari_kode(): void
    {
        $baru = app(Generator::class)(Scramble::getGeneratorConfig('default'));
        $baru = json_decode((string) json_encode($baru), true);

        $this->assertSame(
            $this->seragam($baru),
            $this->seragam($this->spesifikasi()),
            'openapi.json tertinggal dari kode; jalankan php artisan scramble:export --path=openapi.json',
        );
    }

    /** Urutan kunci dan daftar nama diurutkan; alamat server diabaikan. */
    private function seragam(mixed $nilai): mixed
    {
        if (! is_array($nilai)) {
            return $nilai;
        }
        unset($nilai['servers']);
        $nilai = array_map(fn ($v) => $this->seragam($v), $nilai);
        if (! array_is_list($nilai)) {
            ksort($nilai);
        } elseif (array_filter($nilai, 'is_string') === $nilai) {
            sort($nilai);
        }

        return $nilai;
    }

    /** Respons yang dipakai klien harus bertipe lengkap: tanpa objek yang tertulis sebagai array kosong. */
    public function test_respons_yang_dipakai_klien_bertipe_lengkap(): void
    {
        $spec = $this->spesifikasi();
        $data = fn (string $path, string $method = 'get', string $code = '200') => $spec['paths'][$path][$method]['responses'][$code]['content']['application/json']['schema'];

        foreach ([['/v1/auth/login', '200'], ['/v1/auth/register', '201']] as [$path, $code]) {
            $schema = $data($path, 'post', $code);
            $this->assertSame('object', $schema['type'], $path);
            foreach (['user', 'access_token', 'refresh_token', 'token_type', 'expires_in'] as $key) {
                $this->assertArrayHasKey($key, $schema['properties'], "$path.$key");
            }
        }

        $reminder = $data('/v1/reminders')['properties']['data']['items'];
        $this->assertSame('object', $this->resolve($spec, $reminder)['type'] ?? 'object');
        $this->assertArrayHasKey('is_due', $this->properties($spec, $reminder));
        $this->assertArrayHasKey('vehicle', $this->properties($spec, $reminder));

        $invoice = $this->properties($spec, $data('/v1/work-orders/{workOrder}/invoice')['properties']['data']);
        foreach (['work_order', 'customer', 'vehicle', 'payments', 'lines', 'total', 'paid', 'deposit', 'balance', 'status'] as $key) {
            $this->assertArrayHasKey($key, $invoice, "invoice.$key");
        }
        $this->assertArrayHasKey('subtotal', $this->properties($spec, $invoice['lines']['items']));

        $history = $this->properties($spec, $data('/v1/vehicles/{vehicle}/history')['properties']['data']);
        $this->assertSame('string', $this->properties($spec, $history['orders']['items'])['items']['items']['type']);

        $order = $this->properties($spec, $data('/v1/work-orders/{workOrder}')['properties']['data']);
        foreach (['vehicle', 'customer', 'mechanic', 'items'] as $key) {
            $this->assertArrayHasKey($key, $order, "work_order.$key");
        }
        $list = $this->properties($spec, $data('/v1/work-orders')['properties']['data']['items']);
        $this->assertArrayHasKey('vehicle', $list);
        $this->assertArrayHasKey('customer', $list);

        $customer = $this->properties($spec, $data('/v1/customers/{customer}')['properties']['data']);
        $this->assertArrayHasKey('vehicles', $customer);

        $this->assertStringNotContainsString('"allOf"', (string) json_encode($spec), 'Generator klien mengabaikan allOf');

        foreach (['before', 'after'] as $key) {
            $this->assertNotContains('array', (array) $spec['components']['schemas']['AuditLog']['properties'][$key]['type'], "AuditLog.$key");
        }
    }

    /**
     * Menggabungkan $ref dan allOf menjadi satu daftar properti.
     *
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function properties(array $spec, array $schema): array
    {
        $schema = $this->resolve($spec, $schema);
        $props = $schema['properties'] ?? [];
        foreach ($schema['allOf'] ?? [] as $part) {
            $props += $this->properties($spec, $part);
        }

        return $props;
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function resolve(array $spec, array $schema): array
    {
        return isset($schema['$ref']) ? $spec['components']['schemas'][basename($schema['$ref'])] : $schema;
    }

    private function spesifikasi(): array
    {
        return json_decode(File::get(base_path('openapi.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Menyeragamkan parameter rute agar {workOrder} dan {work-order} dianggap sama. */
    private function normalisasi(string $path): string
    {
        return preg_replace('/\{[^}]+\}/', '{}', ltrim($path, '/'));
    }
}
