<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\CatalogItem;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

/** Alur web: masuk lewat sesi, halaman Inertia dirender, lalu API dipanggil memakai cookie sesi (Sanctum stateful). */
class WebFlowTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withHeader('Referer', 'http://localhost')->withHeader('Origin', 'http://localhost');
    }

    public function test_halaman_web_dirender_untuk_pengguna_masuk(): void
    {
        $u = $this->makeUser(Role::Owner);
        $this->actingAs($u);
        foreach (['/dashboard' => 'Dashboard', '/pelanggan' => 'customers/Index', '/order' => 'work-orders/Index',
            '/order/1' => 'work-orders/Show', '/katalog' => 'catalog/Index', '/pengingat' => 'reminders/Index', '/laporan' => 'reports/Daily'] as $url => $page) {
            $this->get($url)->assertInertia(fn (Assert $p) => $p->component($page)->where('auth.user.role', 'owner'));
        }
    }

    public function test_alur_kasir_lewat_sesi_web_dari_pelanggan_sampai_lunas(): void
    {
        $org = Organization::factory()->create();
        $mech = $this->makeUser(Role::Mechanic, $org);
        $cashier = $this->makeUser(Role::Cashier, $org);
        $svc = CatalogItem::factory()->service()->create(['organization_id' => $org->id])->toArray();

        $this->actingAs($cashier); // masuk/keluar web sendiri diuji di WebAuthTest
        $c = $this->postJson('/api/v1/customers', ['name' => 'Pelanggan Fiktif'])->assertCreated()->json('data');
        $v = $this->postJson('/api/v1/vehicles', ['customer_id' => $c['id'], 'plate' => 'B 77 CD', 'brand' => 'Honda'])->assertCreated()->json('data');
        $o = $this->postJson('/api/v1/work-orders', ['vehicle_id' => $v['id'], 'odometer_in_km' => 100, 'mechanic_id' => $mech->id])->assertCreated()->json('data');
        $this->postJson("/api/v1/work-orders/{$o['id']}/items", ['catalog_item_id' => $svc['id'], 'quantity' => 1])->assertCreated();
        foreach (['in_progress', 'done'] as $s) {
            $this->postJson("/api/v1/work-orders/{$o['id']}/status", ['status' => $s])->assertOk();
        }
        $this->postJson("/api/v1/work-orders/{$o['id']}/payments", ['method' => 'cash', 'amount' => 75000])->assertCreated();
        $this->postJson("/api/v1/work-orders/{$o['id']}/status", ['status' => 'picked_up'])->assertOk();
        $this->getJson('/api/v1/reports/daily')->assertForbidden(); // kasir: laporan ditolak server walau lewat web
    }

    public function test_sesi_web_peran_lain_tetap_ditolak_server(): void
    {
        $this->actingAs($this->makeUser(Role::Mechanic));
        $this->postJson('/api/v1/customers', ['name' => 'X'])->assertForbidden();
        $this->get('/laporan')->assertOk(); // kerangka halaman boleh terbuka...
        $this->getJson('/api/v1/reports/daily')->assertForbidden(); // ...tetapi datanya ditolak
    }

    public function test_tamu_ditolak(): void
    {
        $this->get('/order')->assertRedirect('/masuk');
        $this->getJson('/api/v1/work-orders')->assertUnauthorized();
    }
}
