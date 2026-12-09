<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\WorkOrderStatus;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Reminder;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $vehicle = Vehicle::factory()->create(['customer_id' => Customer::factory()->create(['organization_id' => $this->org->id])->id]);
        $order = WorkOrder::factory()->create(['vehicle_id' => $vehicle->id, 'status' => WorkOrderStatus::Pending]);
        WorkOrder::factory()->create(['vehicle_id' => $vehicle->id, 'status' => WorkOrderStatus::Done]);
        Payment::factory()->create(['work_order_id' => $order->id, 'amount' => 70000, 'paid_at' => now()]);
        Reminder::factory()->create(['vehicle_id' => $vehicle->id, 'due_date' => today()]);
        CatalogItem::factory()->create(['organization_id' => $this->org->id, 'type' => 'part', 'stock' => 1, 'reorder_point' => 2]);
    }

    private function dashboard(Role $role): array
    {
        return $this->actAs($this->makeUser($role, $this->org))->getJson('/api/v1/dashboard')->assertOk()->json('data');
    }

    public function test_pemilik_melihat_semua_ringkasan(): void
    {
        $this->assertSame([
            'orders' => ['pending' => 1, 'in_progress' => 0, 'done' => 1],
            'due_reminders' => 1,
            'low_stock' => 1,
            'revenue_today' => 70000,
        ], $this->dashboard(Role::Owner));
    }

    public function test_peran_lain_hanya_mendapat_yang_boleh_dilihat(): void
    {
        $cashier = $this->dashboard(Role::Cashier);
        $this->assertNull($cashier['revenue_today']);
        $this->assertSame(1, $cashier['due_reminders']);

        $warehouse = $this->dashboard(Role::Warehouse);
        $this->assertNull($warehouse['orders']);
        $this->assertNull($warehouse['due_reminders']);
        $this->assertSame(1, $warehouse['low_stock']);

        $mechanic = $this->dashboard(Role::Mechanic);
        $this->assertSame(['pending' => 0, 'in_progress' => 0, 'done' => 0], $mechanic['orders']); // tidak ada yang ditugaskan
        $this->assertNull($mechanic['low_stock']);

        $customer = $this->dashboard(Role::Customer);
        $this->assertSame(0, $customer['due_reminders']);
        $this->assertNull($customer['revenue_today']);
    }
}
