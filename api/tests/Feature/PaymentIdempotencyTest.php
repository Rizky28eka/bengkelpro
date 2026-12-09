<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class PaymentIdempotencyTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private WorkOrder $order;

    protected function setUp(): void
    {
        parent::setUp();
        $org = Organization::factory()->create();
        $this->actAs($this->makeUser(Role::Cashier, $org));
        $this->order = $this->orderWithTotal(100000);
    }

    private function orderWithTotal(int $total): WorkOrder
    {
        $vehicle = Vehicle::factory()->create([
            'customer_id' => Customer::factory()->create(['organization_id' => auth()->user()->organization_id])->id,
        ]);
        $order = WorkOrder::factory()->create(['vehicle_id' => $vehicle->id]);
        $order->items()->create(['type' => 'service', 'name' => 'Servis', 'quantity' => 1, 'unit_price' => $total]);

        return $order;
    }

    private function pay(WorkOrder $order, int $amount, ?string $key): TestResponse
    {
        return $this->postJson("/api/v1/work-orders/{$order->id}/payments", ['method' => 'cash', 'amount' => $amount], $key === null ? [] : ['Idempotency-Key' => $key]);
    }

    public function test_kunci_sama_tidak_mencatat_dua_kali(): void
    {
        $first = $this->pay($this->order, 100000, 'k-1')->assertCreated()->json('data');
        $again = $this->pay($this->order, 100000, 'k-1')->assertCreated()->json('data');

        $this->assertSame($first['id'], $again['id']);
        $this->assertSame(1, Payment::count());
    }

    public function test_kunci_sama_untuk_isi_berbeda_ditolak_409(): void
    {
        $this->pay($this->order, 40000, 'k-1')->assertCreated();

        $this->pay($this->order, 50000, 'k-1')->assertStatus(409);
        $this->pay($this->orderWithTotal(40000), 40000, 'k-1')->assertStatus(409);
        $this->assertSame(1, Payment::count());
    }

    public function test_tanpa_kunci_atau_kunci_berbeda_dicatat_terpisah(): void
    {
        $this->pay($this->order, 10000, null)->assertCreated();
        $this->pay($this->order, 10000, null)->assertCreated();
        $this->pay($this->order, 10000, 'k-2')->assertCreated();
        $this->pay($this->order, 10000, 'k-3')->assertCreated();

        $this->assertSame(4, Payment::count());
    }

    public function test_kunci_terlalu_panjang_ditolak(): void
    {
        $this->pay($this->order, 10000, str_repeat('x', 101))->assertJsonValidationErrors('idempotency_key');
    }
}
