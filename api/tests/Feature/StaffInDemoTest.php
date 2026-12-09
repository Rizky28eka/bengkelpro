<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Organization;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class StaffInDemoTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private const STAFF = ['name' => 'Rudi', 'email' => 'rudi@example.test', 'password' => 'contoh-sandi-123', 'role' => 'mechanic'];

    public function test_bengkel_daftaran_boleh_mengelola_staf_di_mode_demo(): void
    {
        config(['bengkelpro.demo' => true]);
        $this->actAs($this->makeUser(Role::Owner));

        $id = $this->postJson('/api/v1/users', self::STAFF)->assertCreated()->json('data.id');
        $this->postJson("/api/v1/users/$id/revoke")->assertOk()->assertJsonPath('data.revoked', true);
    }

    public function test_bengkel_contoh_tetap_terkunci(): void
    {
        config(['bengkelpro.demo' => true]);
        $this->actAs($this->makeUser(Role::Owner, Organization::factory()->create(['slug' => DemoSeeder::SLUG])));

        $this->postJson('/api/v1/users', self::STAFF)->assertForbidden();
    }

    public function test_daftar_akun_pelanggan_belum_tertaut_untuk_pemilik_dan_kasir(): void
    {
        $org = Organization::factory()->create();
        $free = $this->makeUser(Role::Customer, $org);
        $linked = $this->makeUser(Role::Customer, $org);
        Customer::factory()->create(['organization_id' => $org->id, 'user_id' => $linked->id]);
        $this->makeUser(Role::Customer); // bengkel lain
        $this->makeUser(Role::Mechanic, $org);

        $this->actAs($this->makeUser(Role::Cashier, $org))->getJson('/api/v1/customer-accounts')
            ->assertOk()
            ->assertExactJson(['data' => [['id' => $free->id, 'name' => $free->name, 'email' => $free->email]]]);

        foreach ([Role::Mechanic, Role::Warehouse, Role::Customer] as $role) {
            $this->actAs($this->makeUser($role, $org))->getJson('/api/v1/customer-accounts')->assertForbidden();
        }
    }
}
