<?php

namespace App\Services\Messaging;

use App\Contracts\CustomerMessenger;
use App\Exceptions\MessengerException;

class DisabledMessenger implements CustomerMessenger
{
    public function send(string $phone, string $message, string $idempotencyKey, ?int $organizationId = null): void
    {
        throw new MessengerException('Kanal pesan belum diaktifkan.');
    }
}
