<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebRegisterTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> */
    private function form(array $extra): array
    {
        return $extra + ['name' => 'Andi', 'email' => 'andi@example.test', 'password' => 'rahasia-panjang-1', 'password_confirmation' => 'rahasia-panjang-1'];
    }

    public function test_pemilik_mendapat_bengkel_baru_dan_langsung_masuk(): void
    {
        Organization::factory()->create(['name' => 'Maju Motor', 'slug' => 'maju-motor']);

        $this->post('/daftar', $this->form(['type' => 'owner', 'workshop_name' => 'Maju Motor']))->assertRedirect('/dashboard');

        $user = User::sole();
        $this->assertSame(Role::Owner, $user->role);
        $this->assertAuthenticatedAs($user);
        $org = Organization::findOrFail($user->organization_id);
        $this->assertSame('Maju Motor', $org->name);
        $this->assertNotSame('maju-motor', $org->slug); // kode unik, tidak menumpang bengkel lama
    }

    public function test_pelanggan_bergabung_dengan_kode_dan_tidak_bisa_memilih_peran(): void
    {
        $org = Organization::factory()->create(['slug' => 'maju-motor']);

        $this->post('/daftar', $this->form(['type' => 'customer', 'workshop_code' => 'maju-motor', 'role' => 'owner']))
            ->assertRedirect('/dashboard');

        $this->assertSame([Role::Customer, $org->id], [User::sole()->role, User::sole()->organization_id]);
        $this->assertSame(1, Organization::count());
    }

    public function test_isian_salah_ditolak_tanpa_membuat_apa_pun(): void
    {
        $this->post('/daftar', $this->form(['type' => 'customer', 'workshop_code' => 'tidak-ada']))->assertSessionHasErrors('workshop_code');
        $this->post('/daftar', $this->form(['type' => 'owner']))->assertSessionHasErrors('workshop_name');
        $this->post('/daftar', $this->form(['type' => 'owner', 'workshop_name' => 'X', 'password' => 'pendek', 'password_confirmation' => 'pendek']))->assertSessionHasErrors('password');
        $this->post('/daftar', $this->form(['type' => 'admin']))->assertSessionHasErrors('type');

        $this->assertSame([0, 0], [User::count(), Organization::count()]);
    }

    public function test_boleh_mendaftar_di_mode_demo_dan_halaman_tersedia(): void
    {
        config(['bengkelpro.demo' => true]);
        $this->withoutVite()->get('/daftar')->assertOk();

        $this->post('/daftar', $this->form(['type' => 'owner', 'workshop_name' => 'Coba']))->assertRedirect('/dashboard');
    }

    public function test_kode_bengkel_hanya_dibagikan_ke_pemilik(): void
    {
        $this->post('/daftar', $this->form(['type' => 'owner', 'workshop_name' => 'Maju Motor']));
        $slug = Organization::sole()->slug;
        $this->withoutVite()->get('/dashboard')->assertSee($slug);

        $this->post('/keluar');
        $this->post('/daftar', $this->form(['type' => 'customer', 'workshop_code' => $slug, 'email' => 'budi@example.test']));
        $this->withoutVite()->get('/dashboard')->assertDontSee($slug);
    }
}
