<?php

namespace App\Support;

use RuntimeException;

/**
 * Memeriksa variabel lingkungan wajib saat aplikasi start.
 * Aplikasi menolak berjalan (dengan pesan jelas) bila ada yang kosong.
 */
class EnvValidator
{
    /** @var list<string> */
    public const ALWAYS = ['APP_KEY', 'APP_URL', 'DB_CONNECTION'];

    /** @var list<string> */
    public const MYSQL = ['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME'];

    /** Perintah yang harus bisa jalan sebelum .env lengkap (membuat kunci, composer). */
    public static function isBootstrapCommand(?string $command): bool
    {
        return in_array($command, ['key:generate', 'package:discover', 'list', 'help'], true);
    }

    /**
     * @param  array<string, string|null>  $env
     * @return list<string> nama variabel yang kosong
     */
    public static function missing(array $env): array
    {
        $required = self::ALWAYS;
        if (($env['DB_CONNECTION'] ?? '') === 'mysql') {
            $required = [...$required, ...self::MYSQL];
        }

        return array_values(array_filter(
            $required,
            fn (string $key) => trim((string) ($env[$key] ?? '')) === '',
        ));
    }

    /** @param  array<string, string|null>  $env */
    public static function assert(array $env): void
    {
        $missing = self::missing($env);
        if ($missing !== []) {
            throw new RuntimeException(
                'Konfigurasi tidak lengkap. Variabel wajib kosong: '.implode(', ', $missing).
                '. Salin .env.example ke .env lalu isi nilainya.'
            );
        }
    }

    /** @return array<string, string|null> */
    public static function fromConfig(): array
    {
        $map = [
            'APP_KEY' => 'app.key',
            'APP_URL' => 'app.url',
            'DB_CONNECTION' => 'database.default',
            'DB_HOST' => 'database.connections.mysql.host',
            'DB_PORT' => 'database.connections.mysql.port',
            'DB_DATABASE' => 'database.connections.mysql.database',
            'DB_USERNAME' => 'database.connections.mysql.username',
        ];
        $env = [];
        foreach ($map as $name => $path) {
            $value = config($path);
            $env[$name] = is_scalar($value) ? (string) $value : null;
        }

        return $env;
    }
}
