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
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class WorkOrderCancelTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private Organization $org;

    private User $owner;

    private User $cashier;

    private User $mechanic;

    private CatalogItem $part;

    private int $orderId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->owner = $this->makeUser(Role::Owner, $this->org);
        $this->cashier = $this->makeUser(Role::Cashier, $this->org);
        $this->mechanic = $this->makeUser(Role::Mechanic, $this->org);
        $customer = Customer::factory()->create(['organization_id' => $this->org->id]);
        $vehicle = Vehicle::factory()->create(['customer_id' => $customer->id, 'last_odometer_km' => 100]);
        $this->part = CatalogItem::factory()->create(['organization_id' => $this->org->id, 'stock' => 5, 'price' => 50000]);
        $this->orderId = $this->actAs($this->cashier)->postJson('/api/v1/work-orders', [
            'vehicle_id' => $vehicle->id, 'odometer_in_km' => 100, 'mechanic_id' => $this->mechanic->id,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/work-orders/{$this->orderId}/items", ['catalog_item_id' => $this->part->id, 'quantity' => 2])->assertCreated();
    }

    private function moveTo(string $status): TestResponse
    {
        return $this->postJson("/api/v1/work-orders/{$this->orderId}/status", ['status' => $status]);
    }

    public function test_lompatan_status_ditolak_409(): void
    {
        $this->actAs($this->cashier);
        $this->moveTo('done')->assertStatus(409)->assertJsonStructure(['message']);
        $this->moveTo('pending')->assertStatus(409);
    }

    public function test_pemilik_membatalkan_dan_stok_kembali(): void
    {
        $this->assertSame(3, $this->part->fresh()->stock);

        $this->actAs($this->owner);
        $this->moveTo('cancelled')->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->assertSame(5, $this->part->fresh()->stock);
        $this->assertDatabaseHas('audit_logs', ['action' => 'workorder.status_changed', 'subject_id' => $this->orderId]);
        // catatan pekerjaan tetap ada sebagai riwayat
        $this->assertSame(1, WorkOrder::findOrFail($this->orderId)->items()->count());
        // suku cadang order batal tidak dihitung terpakai, kendaraannya tidak dihitung dikerjakan
        $this->getJson('/api/v1/reports/daily')->assertOk()
            ->assertJsonPath('data.parts_used', [])
            ->assertJsonPath('data.work_orders', 0)
            ->assertJsonPath('data.vehicles', 0);
    }

    public function test_selain_pemilik_tidak_boleh_membatalkan(): void
    {
        $this->actAs($this->cashier);
        $this->moveTo('cancelled')->assertForbidden();
        $this->actAs($this->mechanic);
        $this->moveTo('cancelled')->assertForbidden();
        $this->assertSame(3, $this->part->fresh()->stock);
    }

    public function test_order_batal_tidak_bisa_diubah_lagi(): void
    {
        $this->actAs($this->owner);
        $this->moveTo('cancelled')->assertOk();

        $this->moveTo('in_progress')->assertStatus(409);
        $this->moveTo('cancelled')->assertStatus(409);
        $this->postJson("/api/v1/work-orders/{$this->orderId}/payments", ['method' => 'cash', 'amount' => 1000])
            ->assertJsonValidationErrors('amount');
        $this->postJson("/api/v1/work-orders/{$this->orderId}/assign", ['mechanic_id' => $this->mechanic->id])
            ->assertJsonValidationErrors('mechanic_id');
        $this->assertSame(5, $this->part->fresh()->stock);
    }

    public function test_order_berbayar_atau_selesai_tidak_bisa_dibatalkan(): void
    {
        $this->actAs($this->cashier)->postJson("/api/v1/work-orders/{$this->orderId}/payments", ['method' => 'cash', 'amount' => 1000])->assertCreated();
        $this->actAs($this->owner);
        $this->moveTo('cancelled')->assertJsonValidationErrors('status');

        $paymentId = WorkOrder::findOrFail($this->orderId)->payments()->value('id');
        $this->postJson("/api/v1/payments/{$paymentId}/void")->assertOk();
        $this->moveTo('in_progress')->assertOk();
        $this->moveTo('done')->assertOk();
        $this->moveTo('cancelled')->assertStatus(409);
    }
}
