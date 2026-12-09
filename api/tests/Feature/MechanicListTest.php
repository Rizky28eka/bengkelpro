<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class MechanicListTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    public function test_kasir_melihat_montir_aktif_bengkelnya_tanpa_data_lain(): void
    {
        $org = Organization::factory()->create();
        $mechanic = $this->makeUser(Role::Mechanic, $org);
        $revoked = $this->makeUser(Role::Mechanic, $org);
        $revoked->forceFill(['revoked_at' => now()])->save();
        $this->makeUser(Role::Mechanic); // bengkel lain
        $this->makeUser(Role::Warehouse, $org);

        $this->actAs($this->makeUser(Role::Cashier, $org))->getJson('/api/v1/mechanics')
            ->assertOk()
            ->assertExactJson(['data' => [['id' => $mechanic->id, 'name' => $mechanic->name]]]);
    }

    public function test_selain_yang_boleh_menugaskan_ditolak(): void
    {
        foreach ([Role::Mechanic, Role::Warehouse, Role::Customer] as $role) {
            $this->actAs($this->makeUser($role))->getJson('/api/v1/mechanics')->assertForbidden();
        }
    }
}
