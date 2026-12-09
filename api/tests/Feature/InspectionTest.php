<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class InspectionTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private Organization $org;

    private User $cashier;

    private User $mechanic;

    private int $orderId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->org = Organization::factory()->create();
        $this->cashier = $this->makeUser(Role::Cashier, $this->org);
        $this->mechanic = $this->makeUser(Role::Mechanic, $this->org);
        $vehicle = Vehicle::factory()->create(['last_odometer_km' => 0, 'customer_id' => Customer::factory()->create(['organization_id' => $this->org->id])->id]);
        $this->orderId = $this->actAs($this->cashier)->postJson('/api/v1/work-orders', [
            'vehicle_id' => $vehicle->id, 'odometer_in_km' => 10, 'mechanic_id' => $this->mechanic->id,
        ])->assertCreated()->json('data.id');
    }

    private function items(): array
    {
        return ['items' => [
            ['category' => 'Ban', 'condition' => 'perhatian', 'notes' => 'Aus di sisi kiri'],
            ['category' => 'Rem', 'condition' => 'baik'],
        ]];
    }

    private function save(): array
    {
        return $this->actAs($this->mechanic)->putJson("/api/v1/work-orders/{$this->orderId}/inspection", $this->items())
            ->assertOk()->json('data');
    }

    public function test_montir_mengisi_daftar_periksa_miliknya_dan_membacanya_kembali(): void
    {
        $this->actAs($this->mechanic)->getJson("/api/v1/work-orders/{$this->orderId}/inspection")->assertOk()->assertJsonPath('data', null);

        $saved = $this->save();
        $this->assertCount(2, $saved['items']);
        $this->assertFalse($saved['signed']);

        $this->getJson("/api/v1/work-orders/{$this->orderId}/inspection")->assertOk()->assertJsonPath('data.items.0.category', 'Ban');
        $this->assertTrue(AuditLog::where('action', 'inspection.saved')->exists());
    }

    public function test_simpan_ulang_memperbarui_menambah_dan_menghapus_item(): void
    {
        $saved = $this->save();
        $first = $saved['items'][0]['id'];
        $this->actAs($this->mechanic)->putJson("/api/v1/work-orders/{$this->orderId}/inspection", ['items' => [
            ['id' => $first, 'category' => 'Ban', 'condition' => 'rusak'],
            ['category' => 'Aki', 'condition' => 'baik'],
        ]])->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.condition', 'rusak')
            ->assertJsonPath('data.items.1.category', 'Aki');
    }

    public function test_peran_dan_organisasi_lain_ditolak(): void
    {
        $other = $this->makeUser(Role::Mechanic, $this->org);
        $this->actAs($other)->putJson("/api/v1/work-orders/{$this->orderId}/inspection", $this->items())->assertForbidden();
        $this->actAs($this->makeUser(Role::Warehouse, $this->org))->getJson("/api/v1/work-orders/{$this->orderId}/inspection")->assertForbidden();

        $stranger = $this->makeUser(Role::Owner, Organization::factory()->create());
        $this->actAs($stranger)->getJson("/api/v1/work-orders/{$this->orderId}/inspection")->assertNotFound();
    }

    public function test_pelanggan_hanya_melihat_inspeksi_miliknya_dan_tidak_bisa_mengisi(): void
    {
        $this->save();
        $order = WorkOrder::withoutGlobalScopes()->find($this->orderId);
        $customerUser = $this->makeUser(Role::Customer, $this->org);
        $order->customer->update(['user_id' => $customerUser->id]);

        $this->actAs($customerUser)->getJson("/api/v1/work-orders/{$this->orderId}/inspection")->assertOk();
        $this->putJson("/api/v1/work-orders/{$this->orderId}/inspection", $this->items())->assertForbidden();
        $this->actAs($this->makeUser(Role::Customer, $this->org))->getJson("/api/v1/work-orders/{$this->orderId}/inspection")->assertForbidden();
    }

    public function test_validasi_kondisi_dan_daftar_kosong(): void
    {
        $this->actAs($this->mechanic)->putJson("/api/v1/work-orders/{$this->orderId}/inspection", ['items' => []])->assertUnprocessable();
        $this->putJson("/api/v1/work-orders/{$this->orderId}/inspection", ['items' => [['category' => 'Ban', 'condition' => 'bagus']]])->assertUnprocessable();
    }

    public function test_foto_tersimpan_privat_dan_hanya_terbaca_lewat_tautan_bertanda_tangan(): void
    {
        $item = $this->save()['items'][0]['id'];
        $url = $this->actAs($this->mechanic)->post("/api/v1/work-orders/{$this->orderId}/inspection/items/$item/photo", [
            'photo' => UploadedFile::fake()->image('ban.jpg', 40, 40),
        ], ['Accept' => 'application/json'])->assertOk()->json('data.photo_url');

        $this->assertNotNull($url);
        $this->getJson($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        // tanpa tanda tangan atau diubah: ditolak
        $this->getJson(strtok($url, '?'))->assertForbidden();
        $this->getJson($url.'x')->assertForbidden();
        $this->assertCount(1, Storage::disk('local')->allFiles('inspections'));
    }

    public function test_foto_bukan_gambar_atau_terlalu_besar_ditolak(): void
    {
        $item = $this->save()['items'][0]['id'];
        $path = "/api/v1/work-orders/{$this->orderId}/inspection/items/$item/photo";
        $h = ['Accept' => 'application/json'];
        $this->actAs($this->mechanic)->post($path, ['photo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], $h)->assertUnprocessable();
        $this->post($path, ['photo' => UploadedFile::fake()->image('besar.jpg')->size(6000)], $h)->assertUnprocessable();
    }

    public function test_berkas_di_luar_folder_aplikasi_tidak_bisa_dibaca_walau_tanda_tangan_sah(): void
    {
        Storage::disk('local')->put('rahasia.png', 'x');
        foreach (['rahasia.png', 'inspections/../rahasia.png', 'inspections/1/tidak-ada.png'] as $path) {
            $signed = URL::temporarySignedRoute('files.show', now()->addMinute(), ['path' => $path]);
            $this->getJson($signed)->assertNotFound();
        }
    }

    public function test_tanda_tangan_mengunci_daftar_periksa(): void
    {
        $item = $this->save()['items'][0]['id'];
        $base = "/api/v1/work-orders/{$this->orderId}/inspection";

        $signed = $this->actAs($this->mechanic)->postJson("$base/sign", ['name' => 'Budi Contoh', 'signature' => self::PNG])->assertOk()->json('data');
        $this->assertTrue($signed['signed']);
        $this->assertSame('Budi Contoh', $signed['signature_name']);
        $this->getJson($signed['signature_url'])->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->putJson($base, $this->items())->assertStatus(409);
        $this->postJson("$base/sign", ['name' => 'Lagi', 'signature' => self::PNG])->assertStatus(409);
        $this->post("$base/items/$item/photo", ['photo' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])->assertStatus(409);
        $this->assertTrue(AuditLog::where('action', 'inspection.signed')->exists());
    }

    public function test_tanda_tangan_ditolak_bila_kosong_bukan_png_atau_tanpa_isi(): void
    {
        $base = "/api/v1/work-orders/{$this->orderId}/inspection";
        $this->actAs($this->mechanic)->postJson("$base/sign", ['name' => 'A', 'signature' => self::PNG])->assertNotFound(); // belum ada inspeksi
        $this->save();
        $this->postJson("$base/sign", ['name' => 'A', 'signature' => 'data:image/png;base64,AAAA'])->assertUnprocessable();
        $this->postJson("$base/sign", ['name' => 'A', 'signature' => 'data:text/html;base64,PGI+'])->assertUnprocessable();
        $this->postJson("$base/sign", ['name' => '', 'signature' => self::PNG])->assertUnprocessable();
    }
}
