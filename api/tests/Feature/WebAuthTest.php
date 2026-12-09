<?php

namespace Tests\Feature;

use App\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\MakesUsers;
use Tests\TestCase;

class WebAuthTest extends TestCase
{
    use MakesUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_dashboard_mewajibkan_masuk(): void
    {
        $this->get('/dashboard')->assertRedirect('/masuk');
    }

    public function test_masuk_keluar_lewat_sesi(): void
    {
        $u = $this->makeUser(Role::Cashier);
        $this->post('/masuk', ['email' => $u->email, 'password' => 'password-uji-123'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($u);
        $this->get('/dashboard')->assertInertia(fn (Assert $p) => $p->component('Dashboard')->where('auth.user.role_label', 'Kasir/admin'));

        $this->post('/keluar')->assertRedirect('/masuk');
        $this->assertGuest();
    }

    public function test_kata_sandi_salah_dan_pembatasan(): void
    {
        $u = $this->makeUser(Role::Cashier);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/masuk', ['email' => $u->email, 'password' => 'salah'])->assertSessionHasErrors('email');
        }
        $this->post('/masuk', ['email' => $u->email, 'password' => 'password-uji-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_akun_dicabut_tidak_bisa_masuk(): void
    {
        $u = $this->makeUser(Role::Cashier);
        $u->forceFill(['revoked_at' => now()])->save();
        $this->post('/masuk', ['email' => $u->email, 'password' => 'password-uji-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }
}
