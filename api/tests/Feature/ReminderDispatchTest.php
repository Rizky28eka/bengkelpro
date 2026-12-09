<?php

namespace Tests\Feature;

use App\Contracts\CustomerMessenger;
use App\Enums\Role;
use App\Exceptions\MessengerException;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Reminder;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class ReminderDispatchTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private Organization $org;

    private User $cashier;

    private User $mechanic;

    private Vehicle $vehicle;

    /** @var object{sent: list<array{string, string, string}>, fail: bool}&CustomerMessenger */
    private CustomerMessenger $messenger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-08 09:00:00');
        $this->org = Organization::factory()->create();
        $this->cashier = $this->makeUser(Role::Cashier, $this->org);
        $this->mechanic = $this->makeUser(Role::Mechanic, $this->org);
        $customer = Customer::factory()->create(['organization_id' => $this->org->id, 'phone' => '081200000001']);
        $this->vehicle = Vehicle::factory()->create(['customer_id' => $customer->id, 'plate' => 'B 1 A', 'last_odometer_km' => 10000]);

        $this->messenger = new class implements CustomerMessenger
        {
            public array $sent = [];

            public bool $fail = false;

            public function send(string $phone, string $message, string $idempotencyKey, ?int $organizationId = null): void
            {
                if ($this->fail) {
                    throw new MessengerException('Gerbang pesan menolak.');
                }
                $this->sent[] = [$phone, $message, $idempotencyKey];
            }
        };
        $this->app->instance(CustomerMessenger::class, $this->messenger);
    }

    private function completeOrder(): int
    {
        $id = $this->actAs($this->cashier)->postJson('/api/v1/work-orders', [
            'vehicle_id' => $this->vehicle->id, 'odometer_in_km' => 10500, 'mechanic_id' => $this->mechanic->id,
        ])->assertCreated()->json('data.id');
        $this->postJson("/api/v1/work-orders/$id/items", ['type' => 'service', 'name' => 'Servis', 'quantity' => 1, 'unit_price' => 50000])->assertCreated();
        $this->postJson("/api/v1/work-orders/$id/status", ['status' => 'in_progress'])->assertOk();
        $this->postJson("/api/v1/work-orders/$id/status", ['status' => 'done'])->assertOk();

        return $id;
    }

    private function dueReminder(): Reminder
    {
        return Reminder::factory()->create(['vehicle_id' => $this->vehicle->id, 'due_date' => '2026-12-10']);
    }

    public function test_order_selesai_memberi_tahu_pelanggan_dan_membuat_pengingat_otomatis(): void
    {
        $orderId = $this->completeOrder();

        $this->assertCount(1, $this->messenger->sent);
        [$phone, $message, $key] = $this->messenger->sent[0];
        $this->assertSame('081200000001', $phone);
        $this->assertStringContainsString('B 1 A', $message);
        $this->assertSame("order-done:$orderId", $key);

        $r = Reminder::sole();
        $this->assertSame($orderId, $r->work_order_id);
        $this->assertSame('2027-03-08', $r->due_date->toDateString());
        $this->assertSame(13500, $r->due_odometer_km);
        $this->assertSame($this->org->id, $r->organization_id);
    }

    public function test_pengingat_otomatis_lama_ditutup_dan_input_kasir_tidak_digandakan(): void
    {
        $this->completeOrder();
        $this->travel(1)->days();
        $this->completeOrder();
        $this->assertSame(1, Reminder::whereNull('done_at')->count());
        $this->assertSame(2, Reminder::count());

        Reminder::query()->delete();
        $this->travel(1)->days();
        $id = $this->actAs($this->cashier)->postJson('/api/v1/work-orders', ['vehicle_id' => $this->vehicle->id, 'odometer_in_km' => 10600, 'mechanic_id' => $this->mechanic->id])->json('data.id');
        $this->postJson('/api/v1/reminders', ['vehicle_id' => $this->vehicle->id, 'due_date' => '2027-01-01', 'note' => 'Ganti kampas'])->assertCreated();
        $this->postJson("/api/v1/work-orders/$id/items", ['type' => 'service', 'name' => 'Servis', 'quantity' => 1, 'unit_price' => 1000]);
        $this->postJson("/api/v1/work-orders/$id/status", ['status' => 'in_progress']);
        $this->postJson("/api/v1/work-orders/$id/status", ['status' => 'done'])->assertOk();
        $this->assertSame('Ganti kampas', Reminder::sole()->note);
    }

    public function test_pesan_gagal_tidak_membatalkan_status_selesai(): void
    {
        $this->messenger->fail = true;
        $id = $this->completeOrder();

        $this->assertDatabaseHas('work_orders', ['id' => $id, 'status' => 'done']);
    }

    public function test_perintah_harian_mengirim_yang_jatuh_tempo_sekali_saja(): void
    {
        $due = $this->dueReminder();
        $later = Reminder::factory()->create(['vehicle_id' => $this->vehicle->id, 'due_date' => '2027-06-01']);
        auth()->forgetGuards();

        $this->artisan('reminders:dispatch')->assertSuccessful();
        $this->artisan('reminders:dispatch')->assertSuccessful();

        $this->assertCount(1, $this->messenger->sent);
        $this->assertSame("reminder:{$due->id}:2026-12-08", $this->messenger->sent[0][2]);
        $this->assertSame('sent', $due->fresh()->status);
        $this->assertNotNull($due->fresh()->sent_at);
        $this->assertSame('pending', $later->fresh()->status);
    }

    public function test_kegagalan_satu_pengingat_tercatat_dan_tidak_menghentikan_yang_lain(): void
    {
        $noPhone = Customer::factory()->create(['organization_id' => $this->org->id, 'phone' => null]);
        $other = Vehicle::factory()->create(['customer_id' => $noPhone->id]);
        $bad = Reminder::factory()->create(['vehicle_id' => $other->id, 'due_date' => '2026-12-09']);
        $good = $this->dueReminder();

        $this->artisan('reminders:dispatch')->assertSuccessful();

        $this->assertSame('failed', $bad->fresh()->status);
        $this->assertStringContainsString('nomor telepon', $bad->fresh()->last_error);
        $this->assertSame('sent', $good->fresh()->status);
    }

    public function test_kirim_ulang_manual_hanya_pemilik_dan_kasir(): void
    {
        $this->messenger->fail = true;
        $r = $this->dueReminder();
        $this->actAs($this->cashier)->postJson("/api/v1/reminders/{$r->id}/send")
            ->assertOk()->assertJsonPath('data.status', 'failed')->assertJsonPath('data.last_error', 'Gerbang pesan menolak.');

        $this->messenger->fail = false;
        $this->postJson("/api/v1/reminders/{$r->id}/send")->assertOk()->assertJsonPath('data.status', 'sent')->assertJsonPath('data.last_error', null);

        $this->actAs($this->mechanic)->postJson("/api/v1/reminders/{$r->id}/send")->assertForbidden();
        $this->actAs($this->makeUser(Role::Cashier))->postJson("/api/v1/reminders/{$r->id}/send")->assertNotFound();
    }

    public function test_bawaan_kanal_pesan_mati_dan_tercatat_gagal(): void
    {
        $this->app->forgetInstance(CustomerMessenger::class);
        config(['bengkelpro.messenger' => 'off']);
        $r = $this->dueReminder();

        $this->artisan('reminders:dispatch')->assertSuccessful();

        $this->assertSame('failed', $r->fresh()->status);
        $this->assertStringContainsString('belum diaktifkan', $r->fresh()->last_error);
    }
}
