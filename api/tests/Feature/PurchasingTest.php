<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\CatalogItem;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class PurchasingTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private Organization $org;

    private User $warehouse;

    private CatalogItem $part;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->warehouse = $this->makeUser(Role::Warehouse, $this->org);
        $this->part = CatalogItem::factory()->create(['organization_id' => $this->org->id, 'type' => 'part', 'stock' => 2, 'reorder_point' => 5]);
        $this->actAs($this->warehouse);
    }

    private function supplier(): int
    {
        return $this->postJson('/api/v1/suppliers', ['name' => 'PT Suku Cadang Fiktif', 'phone' => '0215550001'])->assertCreated()->json('data.id');
    }

    private function draft(): int
    {
        return $this->postJson('/api/v1/purchase-orders', [
            'supplier_id' => $this->supplier(),
            'items' => [['catalog_item_id' => $this->part->id, 'quantity' => 10, 'unit_cost' => 40000]],
        ])->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.total', 400000)->json('data.id');
    }

    private function move(int $id, string $action): TestResponse
    {
        return $this->postJson("/api/v1/purchase-orders/$id/$action");
    }

    public function test_menerima_barang_menambah_stok_sekali_dan_mencatat_harga_beli(): void
    {
        $id = $this->draft();
        $this->move($id, 'receive')->assertStatus(409); // belum dipesan
        $this->move($id, 'order')->assertOk()->assertJsonPath('data.status', 'ordered');

        $this->move($id, 'receive')->assertOk()->assertJsonPath('data.status', 'received');
        $this->move($id, 'receive')->assertStatus(409);

        $this->part->refresh();
        $this->assertSame([12, 40000], [$this->part->stock, $this->part->last_cost]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'purchase.received']);
        $this->move($id, 'cancel')->assertStatus(409);
    }

    public function test_pesanan_bisa_dibatalkan_sebelum_diterima(): void
    {
        $id = $this->draft();
        $this->move($id, 'cancel')->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->move($id, 'order')->assertStatus(409);
        $this->assertSame(2, $this->part->fresh()->stock);
    }

    public function test_jasa_atau_item_bengkel_lain_tidak_bisa_dibeli(): void
    {
        $service = CatalogItem::factory()->create(['organization_id' => $this->org->id, 'type' => 'service']);
        $foreign = CatalogItem::factory()->create(['type' => 'part']);
        $supplier = $this->supplier();
        foreach ([$service->id, $foreign->id] as $itemId) {
            $this->postJson('/api/v1/purchase-orders', ['supplier_id' => $supplier, 'items' => [['catalog_item_id' => $itemId, 'quantity' => 1, 'unit_cost' => 1]]])
                ->assertJsonValidationErrors('items');
        }
    }

    public function test_hanya_pemilik_dan_gudang_dan_terpisah_per_bengkel(): void
    {
        $id = $this->draft();
        foreach ([Role::Cashier, Role::Mechanic, Role::Customer] as $role) {
            $this->actAs($this->makeUser($role, $this->org))->getJson('/api/v1/purchase-orders')->assertForbidden();
            $this->getJson('/api/v1/suppliers')->assertForbidden();
        }
        $this->actAs($this->makeUser(Role::Owner));
        $this->move($id, 'order')->assertNotFound();
        $this->getJson('/api/v1/purchase-orders')->assertOk()->assertJsonCount(0, 'data');
    }
}
