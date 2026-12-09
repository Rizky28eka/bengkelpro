<?php

namespace Tests\Feature;

use App\Broadcasting\MechanicOrdersChannel;
use App\Broadcasting\OrganizationOrdersChannel;
use App\Enums\Role;
use App\Events\WorkOrderChanged;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Vehicle;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class RealtimeTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    public function test_perubahan_order_disiarkan_ke_kanal_bengkel_dan_montirnya(): void
    {
        $org = Organization::factory()->create();
        $mechanic = $this->makeUser(Role::Mechanic, $org);
        $vehicle = Vehicle::factory()->create(['customer_id' => Customer::factory()->create(['organization_id' => $org->id])->id, 'last_odometer_km' => 0]);
        Event::fake([WorkOrderChanged::class]);

        $this->actAs($this->makeUser(Role::Cashier, $org));
        $id = $this->postJson('/api/v1/work-orders', ['vehicle_id' => $vehicle->id, 'odometer_in_km' => 1])->json('data.id');
        $this->postJson("/api/v1/work-orders/$id/assign", ['mechanic_id' => $mechanic->id])->assertOk();
        $this->postJson("/api/v1/work-orders/$id/status", ['status' => 'in_progress'])->assertOk();

        Event::assertDispatchedTimes(WorkOrderChanged::class, 3);
        Event::assertDispatched(WorkOrderChanged::class, function (WorkOrderChanged $e) use ($org, $mechanic, $id) {
            $channels = array_map(fn (PrivateChannel $c) => $c->name, $e->broadcastOn());

            return $e->broadcastWith() === ['id' => $id, 'status' => 'in_progress']
                && $channels === ["private-organization.{$org->id}.orders", "private-mechanic.{$mechanic->id}.orders"];
        });
    }

    public function test_hanya_pemilik_dan_kasir_bengkel_itu_yang_boleh_mendengar(): void
    {
        $org = Organization::factory()->create();
        $channel = new OrganizationOrdersChannel;

        $this->assertTrue($channel->join($this->makeUser(Role::Owner, $org), $org->id));
        $this->assertTrue($channel->join($this->makeUser(Role::Cashier, $org), $org->id));
        foreach ([Role::Mechanic, Role::Warehouse, Role::Customer] as $role) {
            $this->assertFalse($channel->join($this->makeUser($role, $org), $org->id), $role->value);
        }
        $this->assertFalse($channel->join($this->makeUser(Role::Owner), $org->id));
    }

    public function test_montir_hanya_mendengar_kanalnya_sendiri(): void
    {
        $mechanic = $this->makeUser(Role::Mechanic);
        $channel = new MechanicOrdersChannel;

        $this->assertTrue($channel->join($mechanic, $mechanic->id));
        $this->assertFalse($channel->join($this->makeUser(Role::Mechanic), $mechanic->id));
    }
}
