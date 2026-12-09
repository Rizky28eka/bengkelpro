<?php

namespace App\Contracts;

use App\Exceptions\MessengerException;

/** Adaptor pengiriman pesan ke pelanggan (WhatsApp dan sejenisnya). */
interface CustomerMessenger
{
    /** @throws MessengerException bila pesan tidak terkirim */
    public function send(string $phone, string $message, string $idempotencyKey, ?int $organizationId = null): void;
}
