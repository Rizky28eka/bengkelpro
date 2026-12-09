<?php

namespace Tests\Feature;

use Tests\TestCase;

class HomeTest extends TestCase
{
    public function test_beranda_merender_halaman_inertia(): void
    {
        $this->withoutVite()->get('/')->assertOk()->assertSee('data-page', false);
    }

    public function test_health_check_ok(): void
    {
        $this->get('/up')->assertOk();
    }
}
