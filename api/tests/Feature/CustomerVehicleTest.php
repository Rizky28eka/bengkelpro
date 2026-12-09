<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class CustomerVehicleTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private Organization $org;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->cashier = $this->makeUser(Role::Cashier, $this->org);
    }

    public function test_alur_kasir_tambah_pelanggan_dan_kendaraan(): void
    {
        $c = $this->actAs($this->cashier)->postJson('/api/v1/customers', ['name' => 'Sari Fiktif', 'phone' => '081234567890'])
            ->assertCreated()->json('data');

        $v = $this->postJson('/api/v1/vehicles', [
            'customer_id' => $c['id'], 'plate' => 'b1234xy', 'brand' => 'Honda', 'model' => 'Beat', 'last_odometer_km' => 12000,
        ])->assertCreated()->json('data');
        $this->assertSame('B 1234 XY', $v['plate']);

        $this->getJson("/api/v1/customers/{$c['id']}")->assertOk()->assertJsonPath('data.vehicles.0.plate', 'B 1234 XY');
        $this->getJson('/api/v1/vehicles?q=1234')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/customers?q=Sari')->assertOk()->assertJsonPath('data.0.vehicles_count', 1);
    }

    public function test_validasi_input(): void
    {
        $this->actAs($this->cashier)->postJson('/api/v1/customers', ['name' => '', 'phone' => '12'])
            ->assertJsonValidationErrors(['name', 'phone']);
        $c = Customer::factory()->create(['organization_id' => $this->org->id]);
        $this->postJson('/api/v1/vehicles', ['customer_id' => $c->id, 'plate' => 'XYZ-!!', 'brand' => 'Honda'])
            ->assertJsonValidationErrors('plate');
    }

    public function test_plat_ganda_dan_kilometer_mundur_ditolak(): void
    {
        $v = Vehicle::factory()->create(['customer_id' => Customer::factory()->create(['organization_id' => $this->org->id])->id, 'plate' => 'D 77 AB', 'last_odometer_km' => 5000]);
        $this->actAs($this->cashier)->postJson('/api/v1/vehicles', ['customer_id' => $v->customer_id, 'plate' => 'd77ab', 'brand' => 'Honda'])
            ->assertJsonValidationErrors('plate');
        $this->patchJson("/api/v1/vehicles/{$v->id}", ['last_odometer_km' => 4000])->assertJsonValidationErrors('last_odometer_km');
        $this->patchJson("/api/v1/vehicles/{$v->id}", ['last_odometer_km' => 6000])->assertOk();
    }

    public function test_peran_tak_berwenang_ditolak_server(): void
    {
        foreach ([Role::Mechanic, Role::Warehouse] as $role) {
            $u = $this->makeUser($role, $this->org);
            $this->actAs($u)->postJson('/api/v1/customers', ['name' => 'X'])->assertForbidden();
            $this->getJson('/api/v1/customers')->assertForbidden();
            $this->getJson('/api/v1/vehicles')->assertForbidden();
        }
        $cust = $this->makeUser(Role::Customer, $this->org);
        $this->actAs($cust)->postJson('/api/v1/customers', ['name' => 'X'])->assertForbidden();
        $this->postJson('/api/v1/vehicles', ['customer_id' => 1, 'plate' => 'B 1 A', 'brand' => 'x'])->assertForbidden();
    }

    public function test_data_organisasi_lain_tidak_terlihat(): void
    {
        $other = Customer::factory()->create();
        $v = Vehicle::factory()->create(['customer_id' => $other->id]);
        $this->actAs($this->cashier)->getJson("/api/v1/customers/{$other->id}")->assertNotFound();
        $this->getJson("/api/v1/vehicles/{$v->id}")->assertNotFound();
        $this->postJson('/api/v1/vehicles', ['customer_id' => $other->id, 'plate' => 'B 9 Z', 'brand' => 'X'])->assertNotFound();
        $this->getJson('/api/v1/customers')->assertJsonPath('total', 0);
    }

    public function test_pelanggan_hanya_melihat_kendaraan_dan_riwayat_sendiri(): void
    {
        $me = $this->makeUser(Role::Customer, $this->org);
        $mine = Customer::factory()->create(['organization_id' => $this->org->id, 'user_id' => $me->id]);
        $myCar = Vehicle::factory()->create(['customer_id' => $mine->id]);
        WorkOrder::factory()->create(['vehicle_id' => $myCar->id]);
        $others = Vehicle::factory()->create(['customer_id' => Customer::factory()->create(['organization_id' => $this->org->id])->id]);

        $this->actAs($me)->getJson('/api/v1/vehicles')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $myCar->id);
        $this->getJson("/api/v1/vehicles/{$myCar->id}/history")->assertOk()->assertJsonCount(1, 'data.orders');
        $this->getJson("/api/v1/vehicles/{$others->id}/history")->assertForbidden();
        $this->getJson('/api/v1/customers')->assertJsonPath('total', 1);
    }

    public function test_tautkan_akun_pelanggan(): void
    {
        $c = Customer::factory()->create(['organization_id' => $this->org->id]);
        $acct = $this->makeUser(Role::Customer, $this->org);
        $staff = $this->makeUser(Role::Mechanic, $this->org);

        $this->actAs($this->cashier)->postJson("/api/v1/customers/{$c->id}/link-user", ['user_id' => $staff->id])->assertJsonValidationErrors('user_id');
        $this->postJson("/api/v1/customers/{$c->id}/link-user", ['user_id' => $acct->id])->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.user_linked', 'subject_id' => $c->id]);

        $c2 = Customer::factory()->create(['organization_id' => $this->org->id]);
        $this->postJson("/api/v1/customers/{$c2->id}/link-user", ['user_id' => $acct->id])->assertJsonValidationErrors('user_id');
    }

    public function test_id_bukan_angka_404(): void
    {
        $this->actAs($this->cashier)->getJson('/api/v1/customers/abc')->assertNotFound();
    }
}
