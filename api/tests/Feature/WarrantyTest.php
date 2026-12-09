<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Reminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warranty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class WarrantyTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private Organization $org;

    private User $cashier;

    private Vehicle $vehicle;

    private CatalogItem $part;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-08 09:00:00');
        $this->org = Organization::factory()->create();
        $this->cashier = $this->makeUser(Role::Cashier, $this->org);
        $this->vehicle = Vehicle::factory()->create([
            'customer_id' => Customer::factory()->create(['organization_id' => $this->org->id])->id,
            'last_odometer_km' => 1000,
        ]);
        $this->part = CatalogItem::factory()->create(['organization_id' => $this->org->id, 'type' => 'part', 'name' => 'Aki', 'stock' => 5, 'warranty_days' => 30, 'warranty_km' => 5000]);
    }

    private function openOrder(int $km): int
    {
        return $this->actAs($this->cashier)->postJson('/api/v1/work-orders', [
            'vehicle_id' => $this->vehicle->id, 'odometer_in_km' => $km,
            'mechanic_id' => $this->makeUser(Role::Mechanic, $this->org)->id,
        ])->assertCreated()->json('data.id');
    }

    private function completeWithPart(): Warranty
    {
        $id = $this->openOrder(1000);
        $this->actAs($this->cashier)->postJson("/api/v1/work-orders/$id/items", ['catalog_item_id' => $this->part->id, 'quantity' => 1])->assertCreated();
        $this->postJson("/api/v1/work-orders/$id/items", ['type' => 'service', 'name' => 'Tanpa garansi', 'quantity' => 1, 'unit_price' => 1000])->assertCreated();
        $this->postJson("/api/v1/work-orders/$id/status", ['status' => 'in_progress'])->assertOk();
        $this->postJson("/api/v1/work-orders/$id/status", ['status' => 'done'])->assertOk();

        return Warranty::sole();
    }

    public function test_garansi_terbit_saat_selesai_dengan_pengingat_dan_pengingat_servis_tetap_dibuat(): void
    {
        $w = $this->completeWithPart();

        $this->assertSame(['Aki', '2027-01-07', 6000], [$w->name, $w->valid_until_date->toDateString(), $w->valid_until_odometer]);
        $this->assertEqualsCanonicalizing(['service', 'warranty'], Reminder::pluck('kind')->all());
        $this->getJson("/api/v1/vehicles/{$this->vehicle->id}/warranties")->assertOk()
            ->assertJsonPath('data.0.name', 'Aki')->assertJsonPath('data.0.status', 'active');

        // servis berikutnya tidak menutup pengingat garansi
        $this->travel(1)->days();
        $id = $this->openOrder(1500);
        $this->postJson("/api/v1/work-orders/$id/items", ['type' => 'service', 'name' => 'Cek', 'quantity' => 1, 'unit_price' => 1]);
        $this->postJson("/api/v1/work-orders/$id/status", ['status' => 'in_progress']);
        $this->postJson("/api/v1/work-orders/$id/status", ['status' => 'done'])->assertOk();
        $this->assertNull(Reminder::where('kind', 'warranty')->sole()->done_at);
    }

    public function test_klaim_sah_sekali_dan_tercatat(): void
    {
        $w = $this->completeWithPart();
        $claim = $this->openOrder(2000);

        $this->actAs($this->cashier)->postJson("/api/v1/warranties/{$w->id}/claim", ['work_order_id' => $claim, 'notes' => 'Aki soak'])
            ->assertCreated();
        $this->getJson("/api/v1/vehicles/{$this->vehicle->id}/warranties")->assertJsonPath('data.0.status', 'claimed');
        $this->assertDatabaseHas('audit_logs', ['action' => 'warranty.claimed']);
        $this->assertNotNull(Reminder::where('kind', 'warranty')->sole()->done_at);

        $this->postJson("/api/v1/warranties/{$w->id}/claim", ['work_order_id' => $claim])->assertJsonValidationErrors('warranty');
    }

    public function test_klaim_lewat_tanggal_atau_kilometer_ditolak(): void
    {
        $w = $this->completeWithPart();
        $over = $this->openOrder(6001);
        $this->actAs($this->cashier)->postJson("/api/v1/warranties/{$w->id}/claim", ['work_order_id' => $over])->assertJsonValidationErrors('warranty');

        $this->travel(31)->days();
        $this->getJson("/api/v1/vehicles/{$this->vehicle->id}/warranties")->assertJsonPath('data.0.status', 'expired');
        $this->actAs($this->cashier)->postJson("/api/v1/warranties/{$w->id}/claim", ['work_order_id' => $over])->assertJsonValidationErrors('warranty');
    }

    public function test_order_klaim_harus_kendaraan_yang_sama_dan_peran_dibatasi(): void
    {
        $w = $this->completeWithPart();
        $other = Vehicle::factory()->create(['customer_id' => $this->vehicle->customer_id, 'last_odometer_km' => 0]);
        $otherOrder = $this->actAs($this->cashier)->postJson('/api/v1/work-orders', ['vehicle_id' => $other->id, 'odometer_in_km' => 1])->json('data.id');
        $this->postJson("/api/v1/warranties/{$w->id}/claim", ['work_order_id' => $otherOrder])->assertJsonValidationErrors('work_order_id');

        foreach ([Role::Mechanic, Role::Warehouse, Role::Customer] as $role) {
            $this->actAs($this->makeUser($role, $this->org))->postJson("/api/v1/warranties/{$w->id}/claim", ['work_order_id' => $otherOrder])->assertForbidden();
        }
        $this->actAs($this->makeUser(Role::Owner))->postJson("/api/v1/warranties/{$w->id}/claim", ['work_order_id' => $otherOrder])->assertNotFound();
        $this->actAs($this->makeUser(Role::Customer, $this->org))->getJson("/api/v1/vehicles/{$this->vehicle->id}/warranties")->assertForbidden();
    }
}
