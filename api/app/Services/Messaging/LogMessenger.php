<?php

namespace App\Services\Messaging;

use App\Contracts\CustomerMessenger;
use Illuminate\Support\Facades\Log;

/** Untuk pengembangan lokal: mencatat bahwa pesan "terkirim" tanpa nomor maupun isi pesan. */
class LogMessenger implements CustomerMessenger
{
    public function send(string $phone, string $message, string $idempotencyKey, ?int $organizationId = null): void
    {
        Log::info('Pesan pelanggan (driver log)', ['key' => $idempotencyKey, 'phone_tail' => substr($phone, -3)]);
    }
}
