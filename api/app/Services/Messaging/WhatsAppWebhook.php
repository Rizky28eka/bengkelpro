<?php

namespace App\Services\Messaging;

use App\Models\Customer;
use App\Models\Message;

/**
 * Memproses muatan webhook gaya WhatsApp Cloud API: status pesan keluar dan pesan masuk.
 * Status hanya maju (sent, delivered, read); "failed" boleh dari status mana pun yang belum dibaca.
 */
class WhatsAppWebhook
{
    public static function sign(string $body, string $secret): string
    {
        return 'sha256='.hash_hmac('sha256', $body, $secret);
    }

    public static function validSignature(string $body, ?string $header, string $secret): bool
    {
        return $secret !== '' && $header !== null && hash_equals(self::sign($body, $secret), $header);
    }

    /** @param array<string, mixed> $payload */
    public function handle(array $payload): int
    {
        $changed = 0;
        foreach ((array) data_get($payload, 'entry', []) as $entry) {
            foreach ((array) data_get($entry, 'changes', []) as $change) {
                $value = (array) data_get($change, 'value', []);
                foreach ((array) data_get($value, 'statuses', []) as $s) {
                    $changed += $this->applyStatus((string) data_get($s, 'id'), (string) data_get($s, 'status'), data_get($s, 'errors.0.title'));
                }
                foreach ((array) data_get($value, 'messages', []) as $m) {
                    $changed += $this->storeInbound((string) data_get($m, 'from'), (string) data_get($m, 'text.body'), (string) data_get($m, 'id'));
                }
            }
        }

        return $changed;
    }

    private function applyStatus(string $providerId, string $status, ?string $error): int
    {
        $row = Message::withoutGlobalScopes()->where('provider_id', $providerId)->where('direction', 'out')->first();
        if ($row === null) {
            return 0; // id tidak dikenal: diabaikan, tidak membocorkan apa pun
        }
        if ($status === 'failed' && $row->status !== 'read') {
            $row->forceFill(['status' => 'failed', 'error' => mb_substr($error ?? 'Gagal terkirim.', 0, 200)])->save();

            return 1;
        }
        if (isset(Message::RANK[$status]) && Message::RANK[$status] > (Message::RANK[$row->status] ?? 0)) {
            $row->forceFill(['status' => $status])->save();

            return 1;
        }

        return 0;
    }

    private function storeInbound(string $from, string $text, string $id): int
    {
        $digits = preg_replace('/\D+/', '', $from) ?? '';
        if ($digits === '' || $text === '' || $id === '') {
            return 0;
        }
        $n = 0;
        // satu pelanggan bisa terdaftar di beberapa bengkel: tiap bengkel menerima salinannya sendiri
        $orgs = Customer::withoutGlobalScopes()->where('phone', 'like', '%'.substr($digits, -9))->pluck('organization_id')->unique();
        foreach ($orgs as $org) {
            $row = Message::withoutGlobalScopes()->firstOrNew(['organization_id' => $org, 'idempotency_key' => "in:$id"]);
            if (! $row->exists) {
                $row->forceFill(['organization_id' => $org, 'idempotency_key' => "in:$id", 'direction' => 'in', 'channel' => 'whatsapp', 'phone' => $digits, 'body' => mb_substr($text, 0, 1000), 'status' => 'received', 'provider_id' => $org === $orgs->first() ? "in.$id" : null])->save();
                $n++;
            }
        }

        return $n;
    }
}
