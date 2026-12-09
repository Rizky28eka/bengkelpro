<?php

namespace Tests\Unit;

use App\Support\EnvValidator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class EnvValidatorTest extends TestCase
{
    public function test_semua_variabel_terisi_lolos(): void
    {
        $env = ['APP_KEY' => 'x', 'APP_URL' => 'http://a', 'DB_CONNECTION' => 'sqlite'];
        $this->assertSame([], EnvValidator::missing($env));
    }

    public function test_variabel_kosong_dilaporkan(): void
    {
        $env = ['APP_KEY' => '', 'APP_URL' => 'http://a', 'DB_CONNECTION' => 'sqlite'];
        $this->assertSame(['APP_KEY'], EnvValidator::missing($env));
    }

    public function test_mysql_mewajibkan_kredensial(): void
    {
        $env = ['APP_KEY' => 'x', 'APP_URL' => 'http://a', 'DB_CONNECTION' => 'mysql', 'DB_HOST' => 'h'];
        $this->assertSame(['DB_PORT', 'DB_DATABASE', 'DB_USERNAME'], EnvValidator::missing($env));
    }

    public function test_perintah_bootstrap_dikecualikan(): void
    {
        $this->assertTrue(EnvValidator::isBootstrapCommand('key:generate'));
        $this->assertFalse(EnvValidator::isBootstrapCommand('migrate'));
    }

    public function test_assert_melempar_pesan_jelas(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Variabel wajib kosong: APP_URL');
        EnvValidator::assert(['APP_KEY' => 'x', 'APP_URL' => ' ', 'DB_CONNECTION' => 'sqlite']);
    }
}
