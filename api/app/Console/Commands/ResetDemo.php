<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ResetDemo extends Command
{
    protected $signature = 'demo:reset';

    protected $description = 'Menghapus semua data lalu memuat ulang data demo fiktif (hanya mode demo)';

    public function handle(): int
    {
        if (! config('bengkelpro.demo')) {
            $this->error('Ditolak: DEMO_MODE tidak aktif. Perintah ini menghapus seluruh data.');

            return self::FAILURE;
        }
        $this->call('migrate:fresh', ['--force' => true, '--seed' => true]);

        return self::SUCCESS;
    }
}
