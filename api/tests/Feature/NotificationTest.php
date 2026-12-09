<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AppNotification;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private Organization $org;

    private User $owner;

    private User $cashier;

    private User $mechanic;

    private User $warehouse;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->owner = $this->makeUser(Role::Owner, $this->org);
        $this->cashier = $this->makeUser(Role::Cashier, $this->org);
        $this->mechanic = $this->makeUser(Role::Mechanic, $this->org);
        $this->warehouse = $this->makeUser(Role::Warehouse, $this->org);
        $this->vehicle = Vehicle::factory()->create(['last_odometer_km' => 0, 'customer_id' => Customer::factory()->create(['organization_id' => $this->org->id])->id]);
    }

    private function newOrder(bool $assign = true): int
    {
        return $this->actAs($this->cashier)->postJson('/api/v1/work-orders', array_filter([
            'vehicle_id' => $this->vehicle->id, 'odometer_in_km' => 5, 'mechanic_id' => $assign ? $this->mechanic->id : null,
        ]))->assertCreated()->json('data.id');
    }

    private function complete(int $id): void
    {
        $this->actAs($this->cashier)->postJson("/api/v1/work-orders/$id/items", ['type' => 'service', 'name' => 'Servis', 'quantity' => 1, 'unit_price' => 1000])->assertCreated();
        $this->postJson("/api/v1/work-orders/$id/status", ['status' => 'in_progress'])->assertOk();
        $this->postJson("/api/v1/work-orders/$id/status", ['status' => 'done'])->assertOk();
    }

    public function test_montir_diberi_tahu_saat_order_ditugaskan_kepadanya(): void
    {
        $id = $this->newOrder();

        $res = $this->actAs($this->mechanic)->getJson('/api/v1/notifications')->assertOk();
        $res->assertJsonPath('unread_count', 1)->assertJsonPath('data.0.type', 'order_assigned')->assertJsonPath('data.0.url', "/order/$id");
        $this->assertSame(0, AppNotification::where('user_id', $this->cashier->id)->count());
    }

    public function test_selesai_memberi_tahu_pemilik_kasir_dan_pelanggan_tertaut(): void
    {
        $customerUser = $this->makeUser(Role::Customer, $this->org);
        $this->vehicle->customer->update(['user_id' => $customerUser->id]);
        $this->complete($this->newOrder());

        foreach ([$this->owner, $this->cashier, $customerUser] as $u) {
            $this->assertSame(1, AppNotification::where('user_id', $u->id)->where('type', 'order_done')->count(), $u->role->value);
        }
        $this->assertSame(0, AppNotification::where('user_id', $this->warehouse->id)->where('type', 'order_done')->count());
        $this->actAs($customerUser)->getJson('/api/v1/notifications')->assertJsonPath('data.0.url', "/kendaraan/{$this->vehicle->id}");
    }

    public function test_stok_menipis_hanya_diperingatkan_saat_melewati_titik_pesan_ulang(): void
    {
        $part = CatalogItem::factory()->create(['organization_id' => $this->org->id, 'type' => 'part', 'name' => 'Aki', 'stock' => 5, 'reorder_point' => 3]);
        $id = $this->newOrder(false);
        $add = fn (int $qty) => $this->actAs($this->cashier)->postJson("/api/v1/work-orders/$id/items", ['catalog_item_id' => $part->id, 'quantity' => $qty])->assertCreated();

        $add(1); // 4 > 3: belum
        $this->assertSame(0, AppNotification::where('type', 'low_stock')->count());
        $add(1); // 3: menyentuh
        $this->assertSame(2, AppNotification::where('type', 'low_stock')->count()); // pemilik dan gudang
        $add(1); // 2: sudah di bawah, tidak mengulang
        $this->assertSame(2, AppNotification::where('type', 'low_stock')->count());
        $this->assertSame(0, AppNotification::where('user_id', $this->mechanic->id)->count());
    }

    public function test_tandai_dibaca_semua_dibaca_dan_milik_orang_lain_ditolak(): void
    {
        $this->newOrder();
        $this->complete($this->newOrder());
        $mine = AppNotification::where('user_id', $this->cashier->id)->firstOrFail();

        $this->actAs($this->owner)->postJson("/api/v1/notifications/{$mine->id}/read")->assertForbidden();
        $this->actAs($this->cashier)->postJson("/api/v1/notifications/{$mine->id}/read")->assertNoContent();
        $this->assertNotNull($mine->fresh()->read_at);

        $this->actAs($this->mechanic)->postJson('/api/v1/notifications/read-all')->assertNoContent();
        $this->getJson('/api/v1/notifications')->assertJsonPath('unread_count', 0);
        // read-all tidak menyentuh milik orang lain
        $this->assertGreaterThan(0, AppNotification::where('user_id', $this->owner->id)->whereNull('read_at')->count());
    }

    public function test_organisasi_lain_tidak_bisa_membuka_notifikasi(): void
    {
        $this->newOrder();
        $id = AppNotification::where('user_id', $this->mechanic->id)->firstOrFail()->id;
        $this->actAs($this->makeUser(Role::Owner, Organization::factory()->create()))->postJson("/api/v1/notifications/$id/read")->assertNotFound();
    }

    public function test_preferensi_mematikan_notifikasi_dalam_aplikasi_per_jenis(): void
    {
        $this->actAs($this->mechanic)->getJson('/api/v1/notification-preferences')->assertOk()->assertJsonCount(3, 'data');
        $this->putJson('/api/v1/notification-preferences', ['preferences' => [
            ['type' => 'order_assigned', 'in_app' => false, 'push' => true, 'email' => false],
        ]])->assertOk();

        $this->newOrder();
        $this->assertSame(0, AppNotification::where('user_id', $this->mechanic->id)->count());
        $this->actAs($this->mechanic)->getJson('/api/v1/notification-preferences')->assertJsonPath('data.1.in_app', false);
    }

    public function test_preferensi_menolak_jenis_tak_dikenal(): void
    {
        $this->actAs($this->mechanic)->putJson('/api/v1/notification-preferences', ['preferences' => [
            ['type' => 'lain', 'in_app' => true, 'push' => true, 'email' => true],
        ]])->assertUnprocessable();
    }
}
