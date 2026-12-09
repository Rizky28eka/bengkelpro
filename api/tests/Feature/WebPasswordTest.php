<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Organization;
use Database\Seeders\DemoSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class WebPasswordTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite(); // CI tidak membangun aset; hanya isi respons yang diperiksa
    }

    public function test_halaman_lupa_dan_atur_ulang_terbuka_untuk_tamu(): void
    {
        $this->get('/lupa-sandi')->assertOk();
        $this->get('/atur-ulang-sandi/abc?email=a@example.test')->assertOk();
    }

    public function test_tautan_di_email_mengarah_ke_halaman_web_dan_jawaban_tidak_membocorkan_akun(): void
    {
        Notification::fake();
        $user = $this->makeUser(Role::Cashier);

        $a = $this->from('/lupa-sandi')->post('/lupa-sandi', ['email' => $user->email])->assertRedirect('/lupa-sandi')->getSession()->get('status');
        $b = $this->from('/lupa-sandi')->post('/lupa-sandi', ['email' => 'tidak-ada@example.test'])->getSession()->get('status');
        $this->assertSame($a, $b);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use ($user) {
            $url = call_user_func(ResetPassword::$createUrlCallback, $user, $n->token);

            return str_contains($url, '/atur-ulang-sandi/'.$n->token) && str_contains($url, urlencode($user->email));
        });
        Notification::assertCount(1);
    }

    public function test_atur_ulang_dengan_token_sah_mengganti_kata_sandi_dan_mencabut_token_ponsel(): void
    {
        $user = $this->makeUser(Role::Cashier);
        $user->createToken('ponsel', ['access']);
        $token = app('auth.password.broker')->createToken($user);

        $this->post('/atur-ulang-sandi', ['token' => $token, 'email' => $user->email, 'password' => 'kata-sandi-baru-1', 'password_confirmation' => 'kata-sandi-baru-1'])
            ->assertRedirect('/masuk');

        $this->assertTrue(Hash::check('kata-sandi-baru-1', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
        // token hanya sekali pakai
        $this->post('/atur-ulang-sandi', ['token' => $token, 'email' => $user->email, 'password' => 'kata-sandi-lain-2', 'password_confirmation' => 'kata-sandi-lain-2'])
            ->assertSessionHasErrors('email');
    }

    public function test_atur_ulang_menolak_token_salah_dan_kata_sandi_lemah(): void
    {
        $user = $this->makeUser(Role::Cashier);
        $this->post('/atur-ulang-sandi', ['token' => 'salah', 'email' => $user->email, 'password' => 'kata-sandi-baru-1', 'password_confirmation' => 'kata-sandi-baru-1'])->assertSessionHasErrors('email');
        $token = app('auth.password.broker')->createToken($user);
        $this->post('/atur-ulang-sandi', ['token' => $token, 'email' => $user->email, 'password' => 'pendek', 'password_confirmation' => 'pendek'])->assertSessionHasErrors('password');
    }

    public function test_ubah_kata_sandi_butuh_sandi_lama_dan_tetap_masuk(): void
    {
        $user = $this->makeUser(Role::Owner);
        $user->update(['password' => 'sandi-lama-12345']);
        $this->actingAs($user)->get('/akun')->assertOk();

        $this->actingAs($user)->post('/akun/sandi', ['current_password' => 'salah', 'password' => 'sandi-baru-12345', 'password_confirmation' => 'sandi-baru-12345'])
            ->assertSessionHasErrors('current_password');
        $this->post('/akun/sandi', ['current_password' => 'sandi-lama-12345', 'password' => 'sandi-lama-12345', 'password_confirmation' => 'sandi-lama-12345'])
            ->assertSessionHasErrors('password');

        $user->createToken('ponsel', ['access']);
        $this->post('/akun/sandi', ['current_password' => 'sandi-lama-12345', 'password' => 'sandi-baru-12345', 'password_confirmation' => 'sandi-baru-12345'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('sandi-baru-12345', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertAuthenticatedAs($user);
    }

    public function test_akun_perlu_masuk_dan_demo_mematikannya_untuk_bengkel_contoh(): void
    {
        $this->get('/akun')->assertRedirect('/masuk');

        config(['bengkelpro.demo' => true]);
        $shared = Organization::factory()->create(['slug' => DemoSeeder::SLUG]);
        $user = $this->makeUser(Role::Owner, $shared);
        $user->update(['password' => 'sandi-lama-12345']);
        $this->actingAs($user)->post('/akun/sandi', ['current_password' => 'sandi-lama-12345', 'password' => 'sandi-baru-12345', 'password_confirmation' => 'sandi-baru-12345'])->assertForbidden();
        $this->assertTrue(Hash::check('sandi-lama-12345', $user->fresh()->password));
    }
}
