<?php

namespace Tests\Feature;

use Tests\TestCase;

class RealtimeConfigTest extends TestCase
{
    public function test_peramban_mendapat_alamat_publik_bukan_alamat_internal_dan_tanpa_rahasia(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'kunci-publik',
            'broadcasting.connections.reverb.secret' => 'rahasia-server',
            'broadcasting.connections.reverb.options.host' => 'reverb-internal',
            'bengkelpro.realtime_public' => ['host' => 'bengkel.example.test', 'port' => 443, 'scheme' => 'https'],
        ]);

        $page = $this->withoutVite()->get('/masuk')->assertOk()->getContent();

        $this->assertStringContainsString('bengkel.example.test', $page);
        $this->assertStringContainsString('kunci-publik', $page);
        $this->assertStringNotContainsString('reverb-internal', $page);
        $this->assertStringNotContainsString('rahasia-server', $page);
    }
}
