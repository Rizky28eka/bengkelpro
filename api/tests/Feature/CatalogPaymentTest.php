<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\OrderItem;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class CatalogPaymentTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private Organization $org;

    private User $owner;

    private User $warehouse;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->owner = $this->makeUser(Role::Owner, $this->org);
        $this->warehouse = $this->makeUser(Role::Warehouse, $this->org);
        $this->cashier = $this->makeUser(Role::Cashier, $this->org);
    }

    public function test_pemilik_membuat_katalog_dan_gudang_mengelola_stok(): void
    {
        $item = $this->actAs($this->owner)->postJson('/api/v1/catalog', [
            'type' => 'part', 'name' => 'Kampas rem', 'sku' => 'KR-01', 'price' => 45000, 'stock' => 4, 'reorder_point' => 5,
        ])->assertCreated()->json('data');
        $this->postJson('/api/v1/catalog', ['type' => 'part', 'name' => 'Dobel', 'sku' => 'KR-01', 'price' => 1])->assertJsonValidationErrors('sku');
        $svc = $this->postJson('/api/v1/catalog', ['type' => 'service', 'name' => 'Tune up', 'price' => 90000, 'stock' => 99])->json('data');
        $this->assertSame(0, $svc['stock']);

        $this->actAs($this->warehouse)->postJson("/api/v1/catalog/{$item['id']}/stock", ['delta' => 10, 'reason' => 'Pembelian'])
            ->assertOk()->assertJsonPath('data.stock', 14);
        $this->postJson("/api/v1/catalog/{$item['id']}/stock", ['delta' => -20, 'reason' => 'Opname'])->assertJsonValidationErrors('delta');
        $this->postJson("/api/v1/catalog/{$svc['id']}/stock", ['delta' => 1, 'reason' => 'x'])->assertJsonValidationErrors('delta');
        $this->assertDatabaseHas('audit_logs', ['action' => 'stock.adjusted', 'subject_id' => $item['id']]);

        $this->patchJson("/api/v1/catalog/{$item['id']}", ['name' => 'Kampas rem depan'])->assertOk();
        $this->patchJson("/api/v1/catalog/{$item['id']}", ['price' => 1])->assertForbidden(); // harga: hanya pemilik
        $this->postJson('/api/v1/catalog', ['type' => 'part', 'name' => 'X', 'price' => 1])->assertForbidden();

        $this->actAs($this->owner)->patchJson("/api/v1/catalog/{$item['id']}", ['price' => 50000])->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'catalog.price_changed', 'subject_id' => $item['id']]);
    }

    public function test_hak_akses_katalog(): void
    {
        $item = CatalogItem::factory()->create(['organization_id' => $this->org->id, 'stock' => 1, 'reorder_point' => 3]);
        $this->actAs($this->cashier)->getJson('/api/v1/catalog?low_stock=1')->assertOk()->assertJsonPath('total', 1);
        $this->postJson("/api/v1/catalog/{$item->id}/stock", ['delta' => 1, 'reason' => 'x'])->assertForbidden();
        $this->patchJson("/api/v1/catalog/{$item->id}", ['name' => 'x'])->assertForbidden();
        $this->actAs($this->makeUser(Role::Mechanic, $this->org))->getJson('/api/v1/catalog')->assertOk();
        $this->actAs($this->makeUser(Role::Customer, $this->org))->getJson('/api/v1/catalog')->assertForbidden();
        $this->actAs($this->makeUser(Role::Owner))->patchJson("/api/v1/catalog/{$item->id}", ['name' => 'x'])->assertNotFound();
    }

    private function orderWithTotal(int $total): WorkOrder
    {
        $o = WorkOrder::factory()->create(['vehicle_id' => Vehicle::factory()->create([
            'customer_id' => Customer::factory()->create(['organization_id' => $this->org->id])->id,
        ])->id]);
        if ($total > 0) {
            OrderItem::factory()->create(['work_order_id' => $o->id, 'unit_price' => $total]);
        }

        return $o;
    }

    public function test_aturan_pembayaran(): void
    {
        $empty = $this->orderWithTotal(0);
        $this->actAs($this->cashier)->postJson("/api/v1/work-orders/{$empty->id}/payments", ['method' => 'cash', 'amount' => 1])->assertJsonValidationErrors('amount');

        $o = $this->orderWithTotal(100000);
        $this->postJson("/api/v1/work-orders/{$o->id}/payments", ['method' => 'qris', 'amount' => 1])->assertJsonValidationErrors('method');
        $this->postJson("/api/v1/work-orders/{$o->id}/payments", ['method' => 'cash', 'amount' => 0])->assertJsonValidationErrors('amount');
        $this->postJson("/api/v1/work-orders/{$o->id}/payments", ['method' => 'cash', 'amount' => 100001])->assertJsonValidationErrors('amount');
        $this->postJson("/api/v1/work-orders/{$o->id}/payments", ['method' => 'transfer', 'amount' => 40000])->assertCreated();
        $this->postJson("/api/v1/work-orders/{$o->id}/payments", ['method' => 'cash', 'amount' => 60001])->assertJsonValidationErrors('amount');
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.created']);
    }

    public function test_pembatalan_pembayaran_hanya_pemilik_dan_tercatat(): void
    {
        $o = $this->orderWithTotal(100000);
        $p = Payment::factory()->create(['work_order_id' => $o->id, 'amount' => 100000]);

        $this->actAs($this->cashier)->postJson("/api/v1/payments/{$p->id}/void")->assertForbidden();
        $this->actAs($this->owner)->postJson("/api/v1/payments/{$p->id}/void")->assertOk();
        $this->postJson("/api/v1/payments/{$p->id}/void")->assertJsonValidationErrors('payment');
        $this->getJson("/api/v1/work-orders/{$o->id}/invoice")->assertJsonPath('data.paid', 0)->assertJsonPath('data.status', 'belum_bayar');

        $log = AuditLog::where('action', 'payment.voided')->firstOrFail();
        $this->assertSame($this->owner->id, $log->user_id);
        $this->assertSame(100000, $log->before['amount']);
    }

    public function test_pembayaran_ditolak_untuk_peran_lain(): void
    {
        $o = $this->orderWithTotal(1000);
        foreach ([Role::Mechanic, Role::Warehouse, Role::Customer] as $role) {
            $this->actAs($this->makeUser($role, $this->org))->postJson("/api/v1/work-orders/{$o->id}/payments", ['method' => 'cash', 'amount' => 1])->assertForbidden();
        }
    }
}
