<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    private const PASS = 'password-uji-123';

    private function login(User $u, string $pass = self::PASS)
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => $pass]);
    }

    public function test_daftar_selalu_menjadi_pelanggan_walau_klien_meminta_peran_lain(): void
    {
        $org = Organization::factory()->create(['slug' => 'bengkel-uji']);
        $res = $this->postJson('/api/v1/auth/register', [
            'name' => 'Budi', 'email' => 'budi@example.test', 'password' => self::PASS, 'password_confirmation' => self::PASS,
            'organization' => 'bengkel-uji', 'role' => 'owner',
        ])->assertCreated();

        $this->assertSame('customer', $res->json('user.role'));
        $this->assertSame($org->id, User::first()->organization_id);
    }

    public function test_daftar_menolak_kata_sandi_lemah_dan_email_ganda(): void
    {
        Organization::factory()->create(['slug' => 'b']);
        $body = ['name' => 'A', 'email' => 'a@example.test', 'password' => 'pendek', 'password_confirmation' => 'pendek', 'organization' => 'b'];
        $this->postJson('/api/v1/auth/register', $body)->assertJsonValidationErrors('password');

        $u = $this->makeUser(Role::Cashier);
        $this->postJson('/api/v1/auth/register', [...$body, 'email' => $u->email, 'password' => self::PASS, 'password_confirmation' => self::PASS])
            ->assertJsonValidationErrors('email');
    }

    public function test_masuk_berhasil_dan_token_akses_bisa_dipakai(): void
    {
        $u = $this->makeUser(Role::Mechanic);
        $tokens = $this->login($u)->assertOk()->json();

        $this->withToken($tokens['access_token'])->getJson('/api/v1/me')->assertOk()->assertJsonPath('user.role', 'mechanic');
    }

    public function test_kata_sandi_salah_dan_akun_tak_ada_memberi_pesan_sama(): void
    {
        $u = $this->makeUser(Role::Cashier);
        $a = $this->login($u, 'salah-salah-1')->assertStatus(422)->json('errors.email.0');
        $b = $this->postJson('/api/v1/auth/login', ['email' => 'tidak-ada@example.test', 'password' => 'x'])->assertStatus(422)->json('errors.email.0');
        $this->assertSame($a, $b);
        $this->assertSame('Email atau kata sandi salah.', $a);
    }

    public function test_percobaan_masuk_dibatasi(): void
    {
        $u = $this->makeUser(Role::Cashier);
        for ($i = 0; $i < 5; $i++) {
            $this->login($u, 'salah-salah-1')->assertStatus(422);
        }
        $this->login($u, 'salah-salah-1')->assertStatus(429)->assertHeader('Retry-After');
        // setelah dibatasi, kata sandi benar pun ditolak sementara
        $this->login($u)->assertStatus(429);
    }

    public function test_token_akses_kedaluwarsa_ditolak(): void
    {
        $u = $this->makeUser(Role::Cashier);
        $tokens = $this->login($u)->json();

        $this->travel(16)->minutes();
        $this->withToken($tokens['access_token'])->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_tanpa_token_ditolak(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_token_pembaruan_tidak_bisa_memanggil_api_biasa_dan_sebaliknya(): void
    {
        $u = $this->makeUser(Role::Cashier);
        $tokens = $this->login($u)->json();

        $this->withToken($tokens['refresh_token'])->getJson('/api/v1/me')->assertForbidden();
        $this->app['auth']->forgetGuards(); // satu proses uji = banyak permintaan; buang pengguna tersimpan
        $this->withToken($tokens['access_token'])->postJson('/api/v1/auth/refresh')->assertForbidden();
    }

    public function test_pembaruan_memutar_token_dan_token_lama_mati(): void
    {
        $u = $this->makeUser(Role::Cashier);
        $old = $this->login($u)->json();

        $new = $this->withToken($old['refresh_token'])->postJson('/api/v1/auth/refresh')->assertOk()->json();
        $this->assertNotSame($old['access_token'], $new['access_token']);

        $this->app['auth']->forgetGuards();
        $this->withToken($old['refresh_token'])->postJson('/api/v1/auth/refresh')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($old['access_token'])->getJson('/api/v1/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($new['access_token'])->getJson('/api/v1/me')->assertOk();
    }

    public function test_token_pembaruan_kedaluwarsa_ditolak(): void
    {
        $u = $this->makeUser(Role::Cashier);
        $tokens = $this->login($u)->json();
        $this->travel(31)->days();
        $this->withToken($tokens['refresh_token'])->postJson('/api/v1/auth/refresh')->assertUnauthorized();
    }

    public function test_keluar_menghapus_semua_token(): void
    {
        $u = $this->makeUser(Role::Cashier);
        $t = $this->login($u)->json();
        $this->withToken($t['access_token'])->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertSame(0, PersonalAccessToken::count());
    }

    public function test_ubah_kata_sandi_mewajibkan_kata_sandi_lama(): void
    {
        $u = $this->makeUser(Role::Cashier);
        $t = $this->login($u)->json();
        $body = ['password' => 'sandi-baru-9876', 'password_confirmation' => 'sandi-baru-9876'];

        $this->withToken($t['access_token'])->postJson('/api/v1/auth/change-password', [...$body, 'current_password' => 'salah'])
            ->assertJsonValidationErrors('current_password');
        $this->withToken($t['access_token'])->postJson('/api/v1/auth/change-password', [...$body, 'current_password' => self::PASS])->assertOk();

        $this->login($u, 'sandi-baru-9876')->assertOk();
        $this->login($u)->assertStatus(422);
    }

    public function test_lupa_kata_sandi_tidak_membocorkan_akun_dan_reset_bekerja(): void
    {
        Notification::fake();
        $u = $this->makeUser(Role::Cashier);

        $a = $this->postJson('/api/v1/auth/forgot-password', ['email' => $u->email])->assertOk()->json('message');
        $b = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'tidak-ada@example.test'])->assertOk()->json('message');
        $this->assertSame($a, $b);
        Notification::assertSentTo($u, ResetPassword::class);
        Notification::assertCount(1);

        $oldTokens = $this->login($u)->json();
        $token = Password::createToken($u);
        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token, 'email' => $u->email, 'password' => 'sandi-baru-9876', 'password_confirmation' => 'sandi-baru-9876',
        ])->assertOk();

        $this->login($u, 'sandi-baru-9876')->assertOk();
        $this->assertNull(PersonalAccessToken::findToken($oldTokens['access_token']));
    }

    public function test_reset_dengan_token_salah_ditolak(): void
    {
        $u = $this->makeUser(Role::Cashier);
        $this->postJson('/api/v1/auth/reset-password', [
            'token' => 'palsu', 'email' => $u->email, 'password' => 'sandi-baru-9876', 'password_confirmation' => 'sandi-baru-9876',
        ])->assertStatus(422);
    }

    public function test_akun_dicabut_ditolak_pada_permintaan_berikutnya(): void
    {
        $u = $this->makeUser(Role::Mechanic);
        $t = $this->login($u)->json();
        $u->forceFill(['revoked_at' => now()])->save();

        $this->withToken($t['access_token'])->getJson('/api/v1/me')->assertUnauthorized();
        $this->login($u)->assertStatus(422);
    }
}
