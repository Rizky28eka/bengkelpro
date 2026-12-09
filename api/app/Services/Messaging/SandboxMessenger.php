<?php

namespace App\Services\Messaging;

use App\Contracts\CustomerMessenger;
use App\Exceptions\MessengerException;
use App\Models\Message;
use Illuminate\Support\Str;

/**
 * Simulasi WhatsApp Business: pesan benar-benar disimpan (riwayat), berstatus "sent", dan statusnya
 * maju lewat webhook yang sama dengan yang dipakai penyedia nyata. Tidak ada pesan yang keluar dari server.
 */
class SandboxMessenger implements CustomerMessenger
{
    public function send(string $phone, string $message, string $idempotencyKey, ?int $organizationId = null): void
    {
        if ($organizationId === null) {
            throw new MessengerException('Bengkel pengirim tidak diketahui.');
        }
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) < 8 || strlen($digits) > 15) {
            throw new MessengerException('Nomor telepon tidak valid.');
        }
        // idempoten: kunci yang sama tidak membuat pesan kedua
        $row = Message::withoutGlobalScopes()->firstOrNew(['organization_id' => $organizationId, 'idempotency_key' => $idempotencyKey]);
        if ($row->exists) {
            return;
        }
        $row->forceFill([
            'organization_id' => $organizationId, 'idempotency_key' => $idempotencyKey, 'direction' => 'out', 'channel' => 'whatsapp', 'phone' => $digits, 'body' => mb_substr($message, 0, 1000),
            'status' => 'sent', 'provider_id' => 'wamid.SANDBOX.'.Str::uuid(),
        ])->save();
    }
}
