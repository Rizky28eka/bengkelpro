<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

/**
 * Klien Dart menolak respons yang tidak memuat kunci wajib, walau nilainya null. Model yang baru dibuat
 * tidak memuat kolom yang tidak diisi, jadi respons 201 diperiksa terhadap spesifikasi.
 */
class CreatedResponseContractTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    public function test_respons_pembuatan_memuat_semua_kunci_wajib(): void
    {
        $org = Organization::factory()->create();
        $this->actAs($this->makeUser(Role::Owner, $org));

        $customer = $this->check('/v1/customers', ['name' => 'Budi']);
        $vehicle = $this->check('/v1/vehicles', ['customer_id' => $customer, 'plate' => 'B 1234 XY', 'brand' => 'Honda']);
        $this->check('/v1/catalog', ['type' => 'service', 'name' => 'Jasa', 'price' => 1000]);
        $this->check('/v1/reminders', ['vehicle_id' => $vehicle, 'note' => 'Oli', 'due_odometer_km' => 5000]);
        $order = $this->check('/v1/work-orders', ['vehicle_id' => $vehicle, 'odometer_in_km' => 10]);
        $this->check("/v1/work-orders/$order/items", ['type' => 'service', 'name' => 'Jasa', 'quantity' => 1, 'unit_price' => 1000], '/v1/work-orders/{workOrder}/items');
        $this->check("/v1/work-orders/$order/payments", ['method' => 'cash', 'amount' => 500], '/v1/work-orders/{workOrder}/payments');
    }

    /** @param  array<string, mixed>  $body */
    private function check(string $path, array $body, ?string $specPath = null): int
    {
        $spec = json_decode((string) file_get_contents(base_path('openapi.json')), true);
        $schema = $spec['paths'][$specPath ?? $path]['post']['responses']['201']['content']['application/json']['schema']['properties']['data'];
        if (isset($schema['$ref'])) {
            $schema = $spec['components']['schemas'][basename($schema['$ref'])];
        }
        $this->assertNotEmpty($schema['required'], $path);

        $data = $this->postJson('/api'.$path, $body)->assertCreated()->json('data');
        $this->assertSame([], array_values(array_diff($schema['required'], array_keys($data))), "kunci wajib hilang pada POST $path");

        return $data['id'];
    }
}
