<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class SearchHealthTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private Organization $org;

    private Vehicle $mine;

    private Vehicle $other;

    private User $customerUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->customerUser = $this->makeUser(Role::Customer, $this->org);
        $mineCustomer = Customer::factory()->create(['organization_id' => $this->org->id, 'name' => 'Budi Contoh', 'user_id' => $this->customerUser->id]);
        $otherCustomer = Customer::factory()->create(['organization_id' => $this->org->id, 'name' => 'Budi Lain']);
        $this->mine = Vehicle::factory()->create(['customer_id' => $mineCustomer->id, 'plate' => 'B 1111 AA']);
        $this->other = Vehicle::factory()->create(['customer_id' => $otherCustomer->id, 'plate' => 'B 2222 BB']);
        CatalogItem::factory()->create(['organization_id' => $this->org->id, 'name' => 'Oli Budiman']);
    }

    private function search(User $u, string $q): array
    {
        return $this->actAs($u)->getJson('/api/v1/search?q='.urlencode($q))->assertOk()->json('data');
    }

    public function test_kasir_menemukan_pelanggan_kendaraan_dan_katalog(): void
    {
        $kinds = collect($this->search($this->makeUser(Role::Cashier, $this->org), 'Budi'))->pluck('kind')->unique()->sort()->values()->all();
        $this->assertSame(['catalog', 'customer'], $kinds);
        $plates = collect($this->search($this->makeUser(Role::Cashier, $this->org), 'B 1111'))->where('kind', 'vehicle')->pluck('title')->all();
        $this->assertSame(['B 1111 AA'], $plates);
    }

    public function test_pelanggan_hanya_menemukan_miliknya_dan_tidak_katalog(): void
    {
        $res = $this->search($this->customerUser, 'Budi');
        $this->assertSame(['Budi Contoh'], collect($res)->pluck('title')->all());
        $this->assertSame([], $this->search($this->customerUser, 'B 2222'));
        $this->assertSame(['B 1111 AA'], collect($this->search($this->customerUser, 'B 1111'))->pluck('title')->all());
    }

    public function test_gudang_hanya_katalog_dan_montir_tidak_melihat_pelanggan(): void
    {
        $this->assertSame(['catalog'], collect($this->search($this->makeUser(Role::Warehouse, $this->org), 'Budi'))->pluck('kind')->unique()->all());
        $this->assertSame([], collect($this->search($this->makeUser(Role::Mechanic, $this->org), 'Budi'))->where('kind', 'customer')->all());
    }

    public function test_input_pendek_tanpa_hasil_dan_organisasi_lain_tidak_bocor(): void
    {
        $owner = $this->makeUser(Role::Owner, $this->org);
        $this->assertSame([], $this->search($owner, 'B'));
        $this->assertSame([], $this->search($this->makeUser(Role::Owner, Organization::factory()->create()), 'Budi'));
        $this->assertSame([], $this->search($owner, '%%')); // wildcard tidak lolos
    }

    public function test_pencarian_perlu_masuk(): void
    {
        $this->getJson('/api/v1/search?q=Budi')->assertUnauthorized();
    }

    public function test_kesehatan_publik_hanya_status_dan_tanpa_rahasia(): void
    {
        $res = $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('status', 'ok');
        $this->assertSame(['status', 'checked_at'], array_keys($res->json()));
        $this->assertStringNotContainsString(config('database.connections.'.config('database.default').'.database') ?? 'x', $res->getContent());
    }

    public function test_rincian_hanya_pemilik_dan_tanpa_string_koneksi(): void
    {
        $this->actAs($this->makeUser(Role::Cashier, $this->org))->getJson('/api/v1/health/details')->assertForbidden();
        $res = $this->actAs($this->makeUser(Role::Owner, $this->org))->getJson('/api/v1/health/details')->assertOk();
        $this->assertCount(4, $res->json('components'));
        $this->assertStringNotContainsString('password', strtolower($res->getContent()));
        $this->assertStringNotContainsString('127.0.0.1', $res->getContent());
    }

    public function test_komponen_kritis_mati_berarti_down_dan_non_kritis_berarti_degraded(): void
    {
        config(['cache.default' => 'array']);
        Schema::drop('jobs'); // antrean tidak kritis
        $this->getJson('/api/v1/health')->assertOk()->assertJsonPath('status', 'degraded');

        config(['bengkelpro.storage_disk' => 'tidak-ada']);
        $this->getJson('/api/v1/health')->assertStatus(503)->assertJsonPath('status', 'down');
    }
}
