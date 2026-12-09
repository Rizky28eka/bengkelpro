<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\OrderItem;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Reminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class ReminderReportTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private Organization $org;

    private User $cashier;

    private Vehicle $vehicle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->cashier = $this->makeUser(Role::Cashier, $this->org);
        $this->vehicle = Vehicle::factory()->create([
            'customer_id' => Customer::factory()->create(['organization_id' => $this->org->id])->id, 'last_odometer_km' => 20000,
        ]);
    }

    public function test_pengingat_wajib_tanggal_atau_kilometer(): void
    {
        $this->actAs($this->cashier)->postJson('/api/v1/reminders', ['vehicle_id' => $this->vehicle->id, 'note' => 'Oli'])->assertJsonValidationErrors('due_date');
        $this->postJson('/api/v1/reminders', ['vehicle_id' => $this->vehicle->id, 'note' => 'Oli', 'due_odometer_km' => 19000])->assertJsonValidationErrors('due_odometer_km');
        $this->postJson('/api/v1/reminders', ['vehicle_id' => $this->vehicle->id, 'note' => 'Oli', 'due_date' => now()->subDay()->toDateString()])->assertJsonValidationErrors('due_date');
        $this->postJson('/api/v1/reminders', ['vehicle_id' => $this->vehicle->id, 'note' => 'Oli', 'due_odometer_km' => 25000])->assertCreated();
    }

    public function test_jatuh_tempo_berdasarkan_tanggal_dan_kilometer(): void
    {
        $this->actAs($this->cashier);
        $soon = $this->postJson('/api/v1/reminders', ['vehicle_id' => $this->vehicle->id, 'note' => 'Tanggal dekat', 'due_date' => now()->addDays(5)->toDateString()])->json('data');
        $this->postJson('/api/v1/reminders', ['vehicle_id' => $this->vehicle->id, 'note' => 'Tanggal jauh', 'due_date' => now()->addDays(60)->toDateString()]);
        $this->postJson('/api/v1/reminders', ['vehicle_id' => $this->vehicle->id, 'note' => 'Km dekat', 'due_odometer_km' => 20400]);
        $this->postJson('/api/v1/reminders', ['vehicle_id' => $this->vehicle->id, 'note' => 'Km jauh', 'due_odometer_km' => 25000]);

        $due = $this->getJson('/api/v1/reminders?due=1')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['Tanggal dekat', 'Km dekat'], array_column($due, 'note'));

        $this->postJson("/api/v1/reminders/{$soon['id']}/done")->assertOk();
        $this->assertCount(1, $this->getJson('/api/v1/reminders?due=1')->json('data'));

        // kilometer kendaraan naik → pengingat km jauh menjadi jatuh tempo
        $this->vehicle->update(['last_odometer_km' => 24600]);
        $this->assertCount(2, $this->getJson('/api/v1/reminders?due=1')->json('data'));
    }

    public function test_akses_pengingat(): void
    {
        $me = $this->makeUser(Role::Customer, $this->org);
        $this->vehicle->customer->update(['user_id' => $me->id]);
        Reminder::factory()->create(['vehicle_id' => $this->vehicle->id]);
        Reminder::factory()->create(['vehicle_id' => Vehicle::factory()->create(['customer_id' => Customer::factory()->create(['organization_id' => $this->org->id])->id])->id]);

        $this->actAs($me)->getJson('/api/v1/reminders')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/reminders', ['vehicle_id' => $this->vehicle->id, 'note' => 'x', 'due_odometer_km' => 30000])->assertForbidden();
        $this->actAs($this->makeUser(Role::Mechanic, $this->org))->getJson('/api/v1/reminders')->assertForbidden();
        $this->actAs($this->cashier)->getJson('/api/v1/reminders')->assertJsonCount(2, 'data');
    }

    public function test_laporan_harian(): void
    {
        $owner = $this->makeUser(Role::Owner, $this->org);
        $this->travelTo(now()->setTime(10, 0));
        $o1 = WorkOrder::factory()->create(['vehicle_id' => $this->vehicle->id]);
        $o2 = WorkOrder::factory()->create(['vehicle_id' => $this->vehicle->id]); // kendaraan sama: dihitung sekali
        OrderItem::factory()->create(['work_order_id' => $o1->id, 'type' => 'part', 'name' => 'Oli', 'quantity' => 2, 'unit_price' => 50000]);
        OrderItem::factory()->create(['work_order_id' => $o2->id, 'type' => 'part', 'name' => 'Oli', 'quantity' => 1, 'unit_price' => 50000]);
        OrderItem::factory()->create(['work_order_id' => $o1->id, 'type' => 'service', 'name' => 'Jasa', 'quantity' => 1, 'unit_price' => 30000]);
        Payment::factory()->create(['work_order_id' => $o1->id, 'method' => 'cash', 'amount' => 70000]);
        Payment::factory()->create(['work_order_id' => $o1->id, 'method' => 'transfer', 'amount' => 30000]);
        Payment::factory()->create(['work_order_id' => $o2->id, 'method' => 'cash', 'amount' => 50000])->forceFill(['voided_at' => now()])->save();
        // organisasi lain tidak ikut terhitung
        $foreign = WorkOrder::factory()->create();
        OrderItem::factory()->create(['work_order_id' => $foreign->id, 'type' => 'part', 'name' => 'Oli', 'quantity' => 9]);
        Payment::factory()->create(['work_order_id' => $foreign->id, 'amount' => 999999]);

        $r = $this->actAs($owner)->getJson('/api/v1/reports/daily?date='.today()->toDateString())->assertOk()->json('data');
        $this->assertSame(100000, $r['revenue']);
        $this->assertSame(['cash' => 70000, 'transfer' => 30000], $r['revenue_by_method']);
        $this->assertSame(1, $r['vehicles']);
        $this->assertSame(2, $r['work_orders']);
        $this->assertSame([['name' => 'Oli', 'quantity' => 3, 'value' => 150000]], $r['parts_used']);

        $this->getJson('/api/v1/reports/daily?date='.today()->subDay()->toDateString())->assertJsonPath('data.revenue', 0);
        $this->getJson('/api/v1/reports/daily?date=kemarin')->assertJsonValidationErrors('date');
    }

    public function test_laporan_hanya_pemilik(): void
    {
        foreach ([Role::Cashier, Role::Mechanic, Role::Warehouse, Role::Customer] as $role) {
            $this->actAs($this->makeUser($role, $this->org))->getJson('/api/v1/reports/daily')->assertForbidden();
        }
    }
}
