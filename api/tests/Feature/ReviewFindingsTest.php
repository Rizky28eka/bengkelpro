<?php

namespace Tests\Feature;

use App\Contracts\CustomerMessenger;
use App\Enums\Role;
use App\Enums\WorkOrderStatus;
use App\Events\WorkOrderChanged;
use App\Jobs\SendReminder;
use App\Models\CatalogItem;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Reminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use App\Services\WorkOrderService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

/** Temuan peninjauan kode: masing-masing tes mereproduksi satu skenario gagal. */
class ReviewFindingsTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private Organization $org;

    private User $owner;

    private Vehicle $vehicle;

    private WorkOrder $order;

    private CatalogItem $part;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create();
        $this->owner = $this->makeUser(Role::Owner, $this->org);
        $customer = Customer::factory()->create(['organization_id' => $this->org->id, 'phone' => '081200000009']);
        $this->vehicle = Vehicle::factory()->create(['customer_id' => $customer->id]);
        $this->order = WorkOrder::factory()->create(['vehicle_id' => $this->vehicle->id]);
        $this->part = CatalogItem::factory()->create(['organization_id' => $this->org->id, 'type' => 'part', 'stock' => 10]);
        $this->actAs($this->owner);
    }

    public function test_item_tidak_bisa_ditambah_pada_order_yang_baru_saja_dibatalkan(): void
    {
        $stale = WorkOrder::findOrFail($this->order->id);
        $this->order->forceFill(['status' => WorkOrderStatus::Cancelled])->save();

        try {
            app(WorkOrderService::class)->addItem($stale, ['catalog_item_id' => $this->part->id, 'quantity' => 2], $this->owner);
            $this->fail('harus ditolak');
        } catch (ValidationException) {
        }
        $this->assertSame(10, $this->part->fresh()->stock);
        $this->assertSame(0, $this->order->items()->count());
    }

    public function test_menghapus_item_yang_sama_dua_kali_hanya_mengembalikan_stok_sekali(): void
    {
        $service = app(WorkOrderService::class);
        $item = $service->addItem($this->order, ['catalog_item_id' => $this->part->id, 'quantity' => 3], $this->owner);
        $copy = clone $item;
        $service->removeItem($this->order, $item);

        try {
            $service->removeItem($this->order, $copy);
        } catch (ModelNotFoundException) {
        }
        $this->assertSame(10, $this->part->fresh()->stock);
    }

    public function test_idempotency_key_kosong_diperlakukan_tanpa_kunci(): void
    {
        $this->order->items()->create(['type' => 'service', 'name' => 'S', 'quantity' => 1, 'unit_price' => 5000]);
        $url = "/api/v1/work-orders/{$this->order->id}/payments";

        $this->postJson($url, ['method' => 'cash', 'amount' => 1000], ['Idempotency-Key' => ''])->assertCreated();
        $this->postJson($url, ['method' => 'cash', 'amount' => 1000], ['Idempotency-Key' => ''])->assertCreated();

        $this->assertSame(2, Payment::count());
    }

    public function test_job_terjadwal_tidak_mengirim_lagi_setelah_dikirim_manual(): void
    {
        $messenger = new class implements CustomerMessenger
        {
            public int $count = 0;

            public function send(string $phone, string $message, string $idempotencyKey, ?int $organizationId = null): void
            {
                $this->count++;
            }
        };
        $this->app->instance(CustomerMessenger::class, $messenger);
        $reminder = Reminder::factory()->create(['vehicle_id' => $this->vehicle->id, 'due_date' => today()]);

        $this->postJson("/api/v1/reminders/{$reminder->id}/send")->assertOk();
        SendReminder::dispatchSync($reminder->id, today()->toDateString(), true);

        $this->assertSame(1, $messenger->count);
    }

    public function test_csv_menetralkan_rumus_setelah_titik_koma(): void
    {
        $this->order->items()->create(['type' => 'part', 'name' => 'x;=1+1', 'quantity' => 1, 'unit_price' => 1]);

        $csv = $this->get('/api/v1/reports/daily.csv')->streamedContent();

        $this->assertStringContainsString("x;'=1+1", $csv);
    }

    public function test_montir_lama_ikut_diberi_tahu_saat_penugasan_berpindah(): void
    {
        $old = $this->makeUser(Role::Mechanic, $this->org);
        $new = $this->makeUser(Role::Mechanic, $this->org);
        $this->order->forceFill(['mechanic_id' => $old->id])->save();
        $this->actAs($this->owner);
        Event::fake([WorkOrderChanged::class]);

        $this->postJson("/api/v1/work-orders/{$this->order->id}/assign", ['mechanic_id' => $new->id])->assertOk();

        Event::assertDispatched(WorkOrderChanged::class, function (WorkOrderChanged $e) use ($old, $new) {
            $names = array_map(fn ($c) => $c->name, $e->broadcastOn());

            return in_array("private-mechanic.{$old->id}.orders", $names, true) && in_array("private-mechanic.{$new->id}.orders", $names, true);
        });
    }

    public function test_tanggal_jatuh_tempo_dikirim_sebagai_tanggal_tanpa_jam(): void
    {
        Reminder::factory()->create(['vehicle_id' => $this->vehicle->id, 'due_date' => '2026-12-10']);

        $this->getJson('/api/v1/reminders')->assertJsonPath('data.0.due_date', '2026-12-10');
    }
}
