<?php

namespace Tests\Feature;

use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    private function login(string $email): string
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => DemoSeeder::PASSWORD])->assertOk()->json('access_token');
    }

    private function fetch(string $token, string $uri)
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson($uri);
    }

    public function test_setiap_peran_bisa_masuk_dan_melihat_data_yang_sesuai(): void
    {
        $this->seed(DemoSeeder::class);
        $this->seed(DemoSeeder::class); // idempoten

        $owner = $this->login('pemilik@example.test');
        $this->fetch($owner, '/api/v1/reports/daily')->assertOk()->assertJsonPath('data.revenue', 50000);
        $this->fetch($owner, '/api/v1/work-orders')->assertJsonPath('total', 5);

        $cashier = $this->login('kasir@example.test');
        $this->fetch($cashier, '/api/v1/customers')->assertJsonPath('total', 3);
        $this->fetch($cashier, '/api/v1/reports/daily')->assertForbidden();

        $mech = $this->login('montir@example.test');
        $this->fetch($mech, '/api/v1/work-orders')->assertJsonPath('total', 4); // semua kecuali yang belum ditugaskan
        $this->fetch($mech, '/api/v1/customers')->assertForbidden();

        $wh = $this->login('gudang@example.test');
        $this->fetch($wh, '/api/v1/catalog?low_stock=1')->assertJsonPath('total', 1);
        $this->fetch($wh, '/api/v1/work-orders')->assertForbidden();

        $cust = $this->login('pelanggan@example.test');
        $this->fetch($cust, '/api/v1/vehicles')->assertJsonPath('total', 1)->assertJsonPath('data.0.plate', 'B 1234 XYZ');
        $this->fetch($cust, '/api/v1/work-orders')->assertJsonPath('total', 2);
        $this->fetch($cust, '/api/v1/reminders')->assertJsonCount(1, 'data');
    }

    public function test_menolak_berjalan_di_produksi(): void
    {
        $this->app['env'] = 'production';
        $this->expectExceptionMessage('Data demo tidak boleh dimuat di produksi.');
        (new DemoSeeder)->run();
    }
}
