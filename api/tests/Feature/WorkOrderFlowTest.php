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

class WorkOrderFlowTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private Organization $org;

    private User $cashier;

    private User $mechanic;

    private User $owner;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->owner = $this->makeUser(Role::Owner, $this->org);
        $this->cashier = $this->makeUser(Role::Cashier, $this->org);
        $this->mechanic = $this->makeUser(Role::Mechanic, $this->org);
        $customer = Customer::factory()->create(['organization_id' => $this->org->id]);
        $this->vehicle = Vehicle::factory()->create(['customer_id' => $customer->id, 'last_odometer_km' => 10000]);
    }

    private function newOrder(array $extra = []): array
    {
        return $this->actAs($this->cashier)->postJson('/api/v1/work-orders', [
            'vehicle_id' => $this->vehicle->id, 'complaint' => 'Rem bunyi', 'odometer_in_km' => 10500, ...$extra,
        ])->assertCreated()->json('data');
    }

    public function test_alur_lengkap_menunggu_dikerjakan_selesai_diambil(): void
    {
        $oil = CatalogItem::factory()->create(['organization_id' => $this->org->id, 'stock' => 5, 'price' => 60000]);
        $o = $this->newOrder();
        $this->assertSame('pending', $o['status']);
        $this->assertMatchesRegularExpression('/^WO-\d{8}-001$/', $o['number']);
        $this->assertSame(10500, $this->vehicle->fresh()->last_odometer_km);

        $this->postJson("/api/v1/work-orders/{$o['id']}/assign", ['mechanic_id' => $this->mechanic->id])->assertOk();

        // montir: mulai, catat suku cadang dari katalog
        $this->actAs($this->mechanic)->postJson("/api/v1/work-orders/{$o['id']}/status", ['status' => 'in_progress'])->assertOk();
        $this->postJson("/api/v1/work-orders/{$o['id']}/items", ['catalog_item_id' => $oil->id, 'quantity' => 2])->assertCreated();
        $this->assertSame(3, $oil->fresh()->stock);
        // montir tidak boleh mengetik harga sendiri
        $this->postJson("/api/v1/work-orders/{$o['id']}/items", ['type' => 'service', 'name' => 'Jasa', 'quantity' => 1, 'unit_price' => 1])
            ->assertJsonValidationErrors('catalog_item_id');

        // kasir: tambah jasa, terima DP
        $this->actAs($this->cashier)->postJson("/api/v1/work-orders/{$o['id']}/items", ['type' => 'service', 'name' => 'Servis rem', 'quantity' => 1, 'unit_price' => 80000])->assertCreated();
        $dp = $this->postJson("/api/v1/work-orders/{$o['id']}/payments", ['method' => 'cash', 'amount' => 100000])->assertCreated()->json('data');
        $this->assertTrue($dp['is_deposit']);

        $this->actAs($this->mechanic)->postJson("/api/v1/work-orders/{$o['id']}/status", ['status' => 'done'])->assertOk();
        $this->postJson("/api/v1/work-orders/{$o['id']}/status", ['status' => 'picked_up'])->assertJsonValidationErrors('status');

        $this->actAs($this->cashier)->postJson("/api/v1/work-orders/{$o['id']}/status", ['status' => 'picked_up'])
            ->assertJsonValidationErrors('status'); // belum lunas
        $inv = $this->getJson("/api/v1/work-orders/{$o['id']}/invoice")->assertOk()->json('data');
        $this->assertSame([200000, 100000, 100000, 100000, 'dp'], [$inv['total'], $inv['paid'], $inv['deposit'], $inv['balance'], $inv['status']]);

        $rest = $this->postJson("/api/v1/work-orders/{$o['id']}/payments", ['method' => 'transfer', 'amount' => 100000])->assertCreated()->json('data');
        $this->assertFalse($rest['is_deposit']);
        $this->postJson("/api/v1/work-orders/{$o['id']}/status", ['status' => 'picked_up'])->assertOk()->assertJsonPath('data.status', 'picked_up');
        $this->getJson("/api/v1/work-orders/{$o['id']}/invoice")->assertJsonPath('data.status', 'lunas')->assertJsonPath('data.balance', 0);

        // setelah diambil, item tidak bisa diubah
        $this->postJson("/api/v1/work-orders/{$o['id']}/items", ['type' => 'service', 'name' => 'X', 'quantity' => 1, 'unit_price' => 1])->assertJsonValidationErrors('status');
        $this->assertDatabaseHas('audit_logs', ['action' => 'workorder.status_changed', 'subject_id' => $o['id']]);
    }

    public function test_status_tidak_bisa_melompat_atau_mundur(): void
    {
        $o = $this->newOrder(['mechanic_id' => $this->mechanic->id]);
        $this->postJson("/api/v1/work-orders/{$o['id']}/status", ['status' => 'done'])->assertStatus(409);
        $this->postJson("/api/v1/work-orders/{$o['id']}/status", ['status' => 'in_progress'])->assertOk();
        $this->postJson("/api/v1/work-orders/{$o['id']}/status", ['status' => 'pending'])->assertStatus(409);
        $this->postJson("/api/v1/work-orders/{$o['id']}/status", ['status' => 'terbang'])->assertJsonValidationErrors('status');
    }

    public function test_syarat_transisi(): void
    {
        $o = $this->newOrder();
        $this->postJson("/api/v1/work-orders/{$o['id']}/status", ['status' => 'in_progress'])->assertJsonValidationErrors('status'); // tanpa montir
        $this->postJson("/api/v1/work-orders/{$o['id']}/assign", ['mechanic_id' => $this->mechanic->id])->assertOk();
        $this->postJson("/api/v1/work-orders/{$o['id']}/status", ['status' => 'in_progress'])->assertOk();
        $this->postJson("/api/v1/work-orders/{$o['id']}/status", ['status' => 'done'])->assertJsonValidationErrors('status'); // tanpa item
    }

    public function test_validasi_pembuatan(): void
    {
        $this->actAs($this->cashier)->postJson('/api/v1/work-orders', ['vehicle_id' => $this->vehicle->id, 'odometer_in_km' => 9000])
            ->assertJsonValidationErrors('odometer_in_km');
        $this->postJson('/api/v1/work-orders', ['vehicle_id' => $this->vehicle->id, 'odometer_in_km' => 10000, 'mechanic_id' => $this->cashier->id])
            ->assertJsonValidationErrors('mechanic_id');
        $this->postJson('/api/v1/work-orders', ['odometer_in_km' => 10000])->assertJsonValidationErrors('vehicle_id');
        $this->postJson('/api/v1/work-orders', ['vehicle_id' => Vehicle::factory()->create()->id, 'odometer_in_km' => 999999])->assertNotFound();
    }

    public function test_nomor_berurutan_dan_tidak_ganda_setelah_hapus(): void
    {
        $a = $this->newOrder();
        $b = $this->newOrder();
        $this->assertStringEndsWith('-002', $b['number']);
        $this->actAs($this->owner)->deleteJson("/api/v1/work-orders/{$a['id']}")->assertNoContent();
        $c = $this->newOrder();
        $this->assertStringEndsWith('-003', $c['number']);
    }

    public function test_hapus_hanya_pemilik_dan_hanya_order_menunggu_tanpa_bayar(): void
    {
        $o = $this->newOrder();
        $this->deleteJson("/api/v1/work-orders/{$o['id']}")->assertForbidden(); // kasir
        $this->postJson("/api/v1/work-orders/{$o['id']}/items", ['type' => 'service', 'name' => 'S', 'quantity' => 1, 'unit_price' => 1000]);
        $this->postJson("/api/v1/work-orders/{$o['id']}/payments", ['method' => 'cash', 'amount' => 500])->assertCreated();
        $this->actAs($this->owner)->deleteJson("/api/v1/work-orders/{$o['id']}")->assertJsonValidationErrors('status');

        $p = $this->newOrder();
        $this->actAs($this->owner)->deleteJson("/api/v1/work-orders/{$p['id']}")->assertNoContent();
        $this->assertDatabaseHas('audit_logs', ['action' => 'workorder.deleted', 'subject_id' => $p['id']]);
    }

    public function test_montir_hanya_order_yang_ditugaskan(): void
    {
        $mine = $this->newOrder(['mechanic_id' => $this->mechanic->id]);
        $other = $this->newOrder();

        $this->actAs($this->mechanic)->getJson('/api/v1/work-orders')->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $mine['id']);
        $this->getJson("/api/v1/work-orders/{$other['id']}")->assertForbidden();
        $this->postJson("/api/v1/work-orders/{$other['id']}/status", ['status' => 'in_progress'])->assertForbidden();
        $this->postJson("/api/v1/work-orders/{$other['id']}/items", ['catalog_item_id' => 1, 'quantity' => 1])->assertForbidden();
        $this->postJson('/api/v1/work-orders', ['vehicle_id' => $this->vehicle->id, 'odometer_in_km' => 20000])->assertForbidden();
        $this->postJson("/api/v1/work-orders/{$mine['id']}/assign", ['mechanic_id' => $this->mechanic->id])->assertForbidden();
        $this->getJson("/api/v1/work-orders/{$mine['id']}/invoice")->assertForbidden();
    }

    public function test_gudang_dan_organisasi_lain_ditolak(): void
    {
        $o = $this->newOrder();
        $this->actAs($this->makeUser(Role::Warehouse, $this->org))->getJson('/api/v1/work-orders')->assertForbidden();
        $this->actAs($this->makeUser(Role::Cashier))->getJson("/api/v1/work-orders/{$o['id']}")->assertNotFound();
    }

    public function test_pelanggan_melihat_order_dan_nota_sendiri_saja(): void
    {
        $me = $this->makeUser(Role::Customer, $this->org);
        $this->vehicle->customer->update(['user_id' => $me->id]);
        $mine = $this->newOrder();
        $otherVehicle = Vehicle::factory()->create(['customer_id' => Customer::factory()->create(['organization_id' => $this->org->id])->id, 'last_odometer_km' => 0]);
        $other = $this->actAs($this->cashier)->postJson('/api/v1/work-orders', ['vehicle_id' => $otherVehicle->id, 'odometer_in_km' => 1])->json('data');

        $this->actAs($me)->getJson('/api/v1/work-orders')->assertJsonPath('total', 1);
        $this->getJson("/api/v1/work-orders/{$mine['id']}/invoice")->assertOk();
        $this->getJson("/api/v1/work-orders/{$other['id']}/invoice")->assertForbidden();
        $this->postJson("/api/v1/work-orders/{$mine['id']}/status", ['status' => 'in_progress'])->assertForbidden();
    }

    public function test_hapus_item_mengembalikan_stok_dan_menjaga_pembayaran(): void
    {
        $oil = CatalogItem::factory()->create(['organization_id' => $this->org->id, 'stock' => 2, 'price' => 50000]);
        $o = $this->newOrder();
        $this->postJson("/api/v1/work-orders/{$o['id']}/items", ['catalog_item_id' => $oil->id, 'quantity' => 3])->assertJsonValidationErrors('quantity');
        $item = $this->postJson("/api/v1/work-orders/{$o['id']}/items", ['catalog_item_id' => $oil->id, 'quantity' => 2])->json('data');
        $this->assertSame(0, $oil->fresh()->stock);

        $this->postJson("/api/v1/work-orders/{$o['id']}/payments", ['method' => 'cash', 'amount' => 60000])->assertCreated();
        $this->deleteJson("/api/v1/work-orders/{$o['id']}/items/{$item['id']}")->assertJsonValidationErrors('item');

        $p = WorkOrder::find($o['id'])->payments()->first();
        $this->actAs($this->owner)->postJson("/api/v1/payments/{$p->id}/void")->assertOk();
        $this->deleteJson("/api/v1/work-orders/{$o['id']}/items/{$item['id']}")->assertNoContent();
        $this->assertSame(2, $oil->fresh()->stock);
    }
}
