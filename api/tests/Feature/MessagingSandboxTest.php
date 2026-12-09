<?php

namespace Tests\Feature;

use App\Contracts\CustomerMessenger;
use App\Enums\Role;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Organization;
use App\Models\SandboxEmail;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Messaging\WhatsAppWebhook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class MessagingSandboxTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private const SECRET = 'rahasia-uji-webhook';

    private Organization $org;

    private User $owner;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['bengkelpro.messenger' => 'sandbox', 'bengkelpro.whatsapp.app_secret' => self::SECRET, 'bengkelpro.whatsapp.verify_token' => 'token-uji']);
        $this->org = Organization::factory()->create();
        $this->owner = $this->makeUser(Role::Owner, $this->org);
        $this->customer = Customer::factory()->create(['organization_id' => $this->org->id, 'name' => 'Budi', 'phone' => '081200000001']);
    }

    private function completeOrder(): void
    {
        $cashier = $this->makeUser(Role::Cashier, $this->org);
        $vehicle = Vehicle::factory()->create(['customer_id' => $this->customer->id, 'last_odometer_km' => 0]);
        $id = $this->actAs($cashier)->postJson('/api/v1/work-orders', ['vehicle_id' => $vehicle->id, 'odometer_in_km' => 1, 'mechanic_id' => $this->makeUser(Role::Mechanic, $this->org)->id])->json('data.id');
        $this->postJson("/api/v1/work-orders/$id/items", ['type' => 'service', 'name' => 'Servis', 'quantity' => 1, 'unit_price' => 1000]);
        $this->postJson("/api/v1/work-orders/$id/status", ['status' => 'in_progress'])->assertOk();
        $this->postJson("/api/v1/work-orders/$id/status", ['status' => 'done'])->assertOk();
    }

    /** @param array<string, mixed> $value */
    private function webhook(array $value, ?string $secret = self::SECRET): TestResponse
    {
        $body = json_encode(['entry' => [['changes' => [['value' => $value]]]]]);
        $headers = $secret === null ? [] : ['X-Hub-Signature-256' => WhatsAppWebhook::sign($body, $secret)];

        return $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json'] + array_combine(array_map(fn ($k) => 'HTTP_'.strtoupper(str_replace('-', '_', $k)), array_keys($headers)), array_values($headers)), $body);
    }

    public function test_order_selesai_menyimpan_pesan_keluar_dan_tidak_menggandakan_saat_diulang(): void
    {
        $this->completeOrder();
        $msg = Message::sole();
        $this->assertSame('out', $msg->direction);
        $this->assertSame('sent', $msg->status);
        $this->assertSame('081200000001', $msg->phone);
        $this->assertStringContainsString('sudah selesai', $msg->body);
        $this->assertNotNull($msg->provider_id);

        app(CustomerMessenger::class)->send('081200000001', 'lagi', $msg->idempotency_key, $this->org->id);
        $this->assertSame(1, Message::count());
    }

    public function test_pengiriman_dari_antrean_tanpa_sesi_tetap_masuk_ke_bengkel_yang_benar(): void
    {
        $this->app['auth']->forgetGuards(); // pekerja antrean tidak punya pengguna yang masuk
        app(CustomerMessenger::class)->send('081200000001', 'Tes', 'antrean:1', $this->org->id);

        $row = Message::withoutGlobalScopes()->sole();
        $this->assertSame($this->org->id, $row->organization_id);
        $this->assertSame('antrean:1', $row->idempotency_key);
    }

    public function test_status_maju_lewat_webhook_bertanda_tangan_dan_tidak_mundur(): void
    {
        $this->completeOrder();
        $id = Message::sole()->provider_id;

        $this->webhook(['statuses' => [['id' => $id, 'status' => 'delivered']]])->assertOk()->assertJsonPath('processed', 1);
        $this->assertSame('delivered', Message::sole()->status);
        $this->webhook(['statuses' => [['id' => $id, 'status' => 'read']]])->assertOk();
        $this->assertSame('read', Message::sole()->status);
        $this->webhook(['statuses' => [['id' => $id, 'status' => 'delivered']]])->assertOk()->assertJsonPath('processed', 0);
        $this->assertSame('read', Message::sole()->status); // tidak mundur
        $this->webhook(['statuses' => [['id' => 'wamid.tidak-dikenal', 'status' => 'read']]])->assertOk()->assertJsonPath('processed', 0);
    }

    public function test_gagal_mencatat_alasan(): void
    {
        $this->completeOrder();
        $id = Message::sole()->provider_id;
        $this->webhook(['statuses' => [['id' => $id, 'status' => 'failed', 'errors' => [['title' => 'Nomor tidak aktif']]]]])->assertOk();
        $this->assertSame('failed', Message::sole()->status);
        $this->assertSame('Nomor tidak aktif', Message::sole()->error);
    }

    public function test_tanda_tangan_salah_hilang_atau_rahasia_kosong_ditolak(): void
    {
        $this->completeOrder();
        $id = Message::sole()->provider_id;
        $value = ['statuses' => [['id' => $id, 'status' => 'read']]];
        $this->webhook($value, 'rahasia-lain')->assertUnauthorized();
        $this->webhook($value, null)->assertUnauthorized();
        config(['bengkelpro.whatsapp.app_secret' => '']);
        $this->webhook($value, '')->assertUnauthorized(); // rahasia kosong tidak boleh membuka pintu
        $this->assertSame('sent', Message::sole()->status);
    }

    public function test_verifikasi_langganan_butuh_token_yang_cocok(): void
    {
        $this->get('/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=token-uji&hub.challenge=12345')->assertOk()->assertSee('12345');
        $this->get('/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=salah&hub.challenge=12345')->assertForbidden();
        config(['bengkelpro.whatsapp.verify_token' => '']);
        $this->get('/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=&hub.challenge=1')->assertForbidden();
    }

    public function test_pesan_masuk_disimpan_untuk_bengkel_pemilik_nomor_dan_tidak_ganda(): void
    {
        $other = Organization::factory()->create();
        Customer::factory()->create(['organization_id' => $other->id, 'phone' => '081299999999']);
        $payload = ['messages' => [['from' => '6281200000001', 'id' => 'ABC', 'text' => ['body' => 'Besok saya ambil']]]];

        $this->webhook($payload)->assertOk()->assertJsonPath('processed', 1);
        $this->webhook($payload)->assertOk()->assertJsonPath('processed', 0); // pengiriman ulang penyedia

        $in = Message::withoutGlobalScopes()->where('direction', 'in')->sole();
        $this->assertSame($this->org->id, $in->organization_id);
        $this->assertSame('received', $in->status);
        $this->actAs($this->owner)->getJson('/api/v1/messages')->assertOk()->assertJsonPath('data.0.body', 'Besok saya ambil')->assertJsonPath('data.0.customer', 'Budi');
    }

    public function test_riwayat_hanya_untuk_pemilik_dan_kasir_dengan_nomor_tersamar_dan_per_bengkel(): void
    {
        $this->completeOrder();
        $res = $this->actAs($this->owner)->getJson('/api/v1/messages')->assertOk();
        $this->assertSame('••••001', $res->json('data.0.phone_masked'));
        $this->assertStringNotContainsString('081200000001', $res->getContent());
        $this->assertTrue($res->json('sandbox'));

        $this->actAs($this->makeUser(Role::Mechanic, $this->org))->getJson('/api/v1/messages')->assertForbidden();
        $this->actAs($this->makeUser(Role::Customer, $this->org))->getJson('/api/v1/messages')->assertForbidden();
        $this->actAs($this->makeUser(Role::Owner, Organization::factory()->create()))->getJson('/api/v1/messages')->assertJsonCount(0, 'data');
    }

    public function test_kirim_manual_dan_simulasi_balasan_serta_status(): void
    {
        $this->actAs($this->owner)->postJson('/api/v1/messages', ['customer_id' => $this->customer->id, 'text' => 'Halo Budi'])->assertCreated();
        $msg = Message::sole();
        $this->postJson("/api/v1/messages/{$msg->id}/simulate", ['event' => 'read'])->assertOk()->assertJsonPath('data.changed', 1);
        $this->assertSame('read', $msg->fresh()->status);
        $this->postJson("/api/v1/messages/{$msg->id}/simulate", ['event' => 'reply', 'text' => 'Siap'])->assertOk();
        $this->assertSame(1, Message::where('direction', 'in')->count());
        $this->postJson("/api/v1/messages/{$msg->id}/simulate", ['event' => 'reply'])->assertOk(); // tanpa teks: balasan bawaan
        $this->assertSame('Baik, terima kasih.', Message::where('direction', 'in')->orderByDesc('id')->value('body'));
        $this->postJson("/api/v1/messages/{$msg->id}/simulate", ['event' => 'meledak'])->assertUnprocessable();
    }

    public function test_kirim_manual_menolak_pelanggan_tanpa_nomor_atau_nomor_tak_valid_dan_peran_lain(): void
    {
        $noPhone = Customer::factory()->create(['organization_id' => $this->org->id, 'phone' => null]);
        $this->actAs($this->owner)->postJson('/api/v1/messages', ['customer_id' => $noPhone->id, 'text' => 'x'])->assertUnprocessable();
        $bad = Customer::factory()->create(['organization_id' => $this->org->id, 'phone' => '12']);
        $this->postJson('/api/v1/messages', ['customer_id' => $bad->id, 'text' => 'x'])->assertUnprocessable();
        $this->actAs($this->makeUser(Role::Mechanic, $this->org))->postJson('/api/v1/messages', ['customer_id' => $this->customer->id, 'text' => 'x'])->assertForbidden();
        $this->assertSame(0, Message::count());
    }

    public function test_simulasi_hanya_di_driver_sandbox(): void
    {
        $this->actAs($this->owner)->postJson('/api/v1/messages', ['customer_id' => $this->customer->id, 'text' => 'Halo'])->assertCreated();
        config(['bengkelpro.messenger' => 'log']);
        $this->postJson('/api/v1/messages/'.Message::sole()->id.'/simulate', ['event' => 'read'])->assertNotFound();
    }

    public function test_email_sandbox_menyimpan_surat_atur_ulang_dan_hanya_pemilik_membacanya(): void
    {
        config(['mail.default' => 'sandbox']);
        $user = $this->makeUser(Role::Cashier, $this->org);
        Password::sendResetLink(['email' => $user->email]);

        $mail = SandboxEmail::withoutGlobalScopes()->sole();
        $this->assertSame($user->email, $mail->to);
        $this->assertSame($this->org->id, $mail->organization_id);
        $this->assertStringContainsString('/atur-ulang-sandi/', $mail->body);

        $this->actAs($this->owner)->getJson('/api/v1/emails')->assertOk()->assertJsonCount(1, 'data');
        $this->actAs($user)->getJson('/api/v1/emails')->assertForbidden();
        $this->actAs($this->makeUser(Role::Owner, Organization::factory()->create()))->getJson('/api/v1/emails')->assertJsonCount(0, 'data');
    }
}
