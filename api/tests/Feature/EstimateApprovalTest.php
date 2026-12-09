<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class EstimateApprovalTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private Organization $org;

    private User $cashier;

    private WorkOrder $order;

    private CatalogItem $part;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->cashier = $this->makeUser(Role::Cashier, $this->org);
        $customer = Customer::factory()->create(['organization_id' => $this->org->id, 'name' => 'Nama Rahasia', 'phone' => '081299999999']);
        $vehicle = Vehicle::factory()->create(['customer_id' => $customer->id, 'plate' => 'B 7 ES']);
        $this->order = WorkOrder::factory()->create(['vehicle_id' => $vehicle->id]);
        $this->part = CatalogItem::factory()->create(['organization_id' => $this->org->id, 'type' => 'part', 'name' => 'Kampas', 'price' => 85000, 'stock' => 5]);
    }

    private function send(): string
    {
        return $this->actAs($this->cashier)->postJson("/api/v1/work-orders/{$this->order->id}/estimates", ['items' => [
            ['catalog_item_id' => $this->part->id, 'quantity' => 2],
            ['type' => 'service', 'name' => 'Pasang kampas', 'quantity' => 1, 'unit_price' => 50000],
        ]])->assertCreated()->json('token');
    }

    private function guest(): void
    {
        $this->app['auth']->forgetGuards();
    }

    /** @return array<int, array{id: int, approved: bool}> */
    private function decisions(string $token, bool ...$approved): array
    {
        $items = $this->getJson("/api/v1/public/estimates/$token")->json('data.items');

        return array_map(fn (array $item, bool $ok) => ['id' => $item['id'], 'approved' => $ok], $items, $approved);
    }

    public function test_pelanggan_menyetujui_sebagian_dan_hanya_itu_yang_masuk_order(): void
    {
        $token = $this->send();
        $this->guest();

        $view = $this->getJson("/api/v1/public/estimates/$token")->assertOk();
        $view->assertJsonPath('data.plate', 'B 7 ES')->assertJsonPath('data.total', 220000);
        $this->assertStringNotContainsString('Rahasia', $view->getContent());
        $this->assertStringNotContainsString('081299999999', $view->getContent());
        $this->assertDatabaseMissing('work_order_estimates', ['token_hash' => $token]);

        // harga katalog naik setelah estimasi dikirim: pelanggan tetap membayar yang ia setujui
        $this->part->update(['price' => 99000]);
        $this->postJson("/api/v1/public/estimates/$token", ['decisions' => $this->decisions($token, true, false)])->assertOk();

        $items = $this->order->items()->get();
        $this->assertSame([['Kampas', 2, 85000]], $items->map(fn ($i) => [$i->name, $i->quantity, $i->unit_price])->all());
        $this->assertSame(3, $this->part->fresh()->stock);
        $this->assertDatabaseHas('audit_logs', ['action' => 'estimate.responded', 'organization_id' => $this->org->id, 'user_id' => null]);
    }

    public function test_jawaban_hanya_sekali(): void
    {
        $token = $this->send();
        $this->guest();
        $body = ['decisions' => $this->decisions($token, true, true)];

        $this->postJson("/api/v1/public/estimates/$token", $body)->assertOk();
        $this->postJson("/api/v1/public/estimates/$token", $body)->assertStatus(409);
        $this->assertSame(2, $this->order->items()->count());
        $this->assertSame(3, $this->part->fresh()->stock);
    }

    public function test_semua_item_harus_dijawab(): void
    {
        $token = $this->send();
        $this->guest();

        $this->postJson("/api/v1/public/estimates/$token", ['decisions' => array_slice($this->decisions($token, true, true), 0, 1)])
            ->assertJsonValidationErrors('decisions');
        $this->assertSame(0, $this->order->items()->count());
    }

    public function test_tautan_kedaluwarsa_diganti_atau_salah(): void
    {
        $old = $this->send();
        $new = $this->send();
        $this->guest();
        $this->getJson("/api/v1/public/estimates/$old")->assertNotFound();
        $this->getJson('/api/v1/public/estimates/'.str_repeat('a', 64))->assertNotFound();

        $this->travel(49)->hours();
        $this->getJson("/api/v1/public/estimates/$new")->assertStatus(410);
        $this->postJson("/api/v1/public/estimates/$new", ['decisions' => [['id' => 1, 'approved' => true]]])->assertStatus(410);
    }

    public function test_stok_kurang_membatalkan_seluruh_jawaban(): void
    {
        $token = $this->send();
        $this->guest();
        $body = ['decisions' => $this->decisions($token, true, true)];
        $this->part->update(['stock' => 1]);

        $this->postJson("/api/v1/public/estimates/$token", $body)->assertJsonValidationErrors('quantity');
        $this->assertSame(0, $this->order->items()->count());
        $this->part->update(['stock' => 5]);
        $this->postJson("/api/v1/public/estimates/$token", $body)->assertOk();
    }

    public function test_hanya_sebelum_pekerjaan_dimulai_dan_hanya_pemilik_atau_kasir_bengkel_itu(): void
    {
        $url = "/api/v1/work-orders/{$this->order->id}/estimates";
        $body = ['items' => [['type' => 'service', 'name' => 'Cek', 'quantity' => 1, 'unit_price' => 1000]]];

        foreach ([Role::Mechanic, Role::Warehouse, Role::Customer] as $role) {
            $this->actAs($this->makeUser($role, $this->org))->postJson($url, $body)->assertForbidden();
        }
        $this->actAs($this->makeUser(Role::Owner))->postJson($url, $body)->assertNotFound();

        $this->order->forceFill(['status' => 'in_progress'])->save();
        $this->actAs($this->cashier)->postJson($url, $body)->assertStatus(409);
    }

    public function test_staf_bengkel_lain_yang_sedang_masuk_tetap_bisa_membuka_tautan(): void
    {
        $token = $this->send();

        $this->actAs($this->makeUser(Role::Owner))->getJson("/api/v1/public/estimates/$token")->assertOk();
    }
}
