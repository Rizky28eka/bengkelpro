<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class DemoModeTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    public function test_tombol_demo_memasukkan_peran_yang_dipilih(): void
    {
        config(['bengkelpro.demo' => true]);
        $this->seed(DemoSeeder::class);

        $this->post('/masuk/demo', ['role' => 'mechanic'])->assertRedirect('/dashboard');

        $this->assertSame('montir@example.test', auth()->user()->email);
    }

    public function test_tombol_demo_tidak_ada_di_luar_mode_demo(): void
    {
        $this->seed(DemoSeeder::class);

        $this->post('/masuk/demo', ['role' => 'owner'])->assertNotFound();
        $this->assertGuest();
    }

    public function test_aksi_yang_bisa_merusak_demo_dimatikan(): void
    {
        config(['bengkelpro.demo' => true]);
        $owner = $this->makeUser(Role::Owner, Organization::factory()->create(['slug' => DemoSeeder::SLUG]));
        $other = $this->makeUser(Role::Cashier, Organization::findOrFail($owner->organization_id));
        $this->actAs($owner);

        $this->postJson('/api/v1/users', ['name' => 'x', 'email' => 'x@example.test', 'password' => 'abcdefghij1', 'role' => 'owner'])->assertForbidden();
        $this->patchJson("/api/v1/users/{$other->id}/role", ['role' => 'mechanic'])->assertForbidden();
        $this->postJson("/api/v1/users/{$other->id}/revoke")->assertForbidden();
        $this->postJson('/api/v1/auth/change-password', [])->assertForbidden();
        // jalur tanpa masuk
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/register', [])->assertForbidden();
        $this->postJson('/api/v1/auth/forgot-password', [])->assertForbidden();
        $this->postJson('/api/v1/auth/reset-password', [])->assertForbidden();
        $this->assertSame(2, User::count());
    }

    public function test_di_luar_mode_demo_aksi_itu_tetap_berjalan(): void
    {
        $this->actAs($this->makeUser(Role::Owner))
            ->postJson('/api/v1/users', ['name' => 'x', 'email' => 'x@example.test', 'password' => 'abcdefghij1', 'role' => 'cashier'])
            ->assertCreated();
    }

    public function test_data_demo_boleh_dimuat_di_produksi_hanya_dalam_mode_demo(): void
    {
        $this->app['env'] = 'production';
        config(['bengkelpro.demo' => true]);
        (new DemoSeeder)->run(); // `db:seed` di produksi meminta konfirmasi; reset memakai --force

        $statuses = WorkOrder::query()->toBase()->distinct()->pluck('status')->sort()->values()->all();
        $this->assertSame(['done', 'in_progress', 'pending', 'picked_up'], $statuses);
    }

    public function test_reset_demo_menolak_di_luar_mode_demo(): void
    {
        $this->makeUser(Role::Owner);

        $this->artisan('demo:reset')->assertFailed();
        $this->assertSame(1, User::count());
    }
}
