<?php

namespace App\Services;

use App\Models\AppNotification;
use App\Models\NotificationPreference;
use App\Models\User;

/**
 * Titik tunggal notifikasi. Penyimpanan di dalam aplikasi (in_app) selalu menjadi sumber kebenaran;
 * kegagalan kanal lain tidak boleh menggagalkannya. Kanal push dan email baru berupa preferensi.
 */
class Notifier
{
    /** Jenis notifikasi dan labelnya di layar preferensi. */
    public const TYPES = [
        'order_done' => 'Kendaraan selesai dikerjakan',
        'order_assigned' => 'Order ditugaskan kepada saya',
        'low_stock' => 'Stok suku cadang menipis',
    ];

    /** @param iterable<User> $users */
    public function send(iterable $users, string $type, string $title, ?string $body = null, ?string $url = null): int
    {
        abort_unless(isset(self::TYPES[$type]), 500, "Jenis notifikasi tidak dikenal: $type");
        $sent = 0;
        foreach ($users as $user) {
            if (! $this->preference($user, $type)['in_app']) {
                continue;
            }
            $n = new AppNotification(['type' => $type, 'title' => $title, 'body' => $body, 'url' => $url]);
            $n->forceFill(['organization_id' => $user->organization_id, 'user_id' => $user->id])->save();
            $sent++;
        }

        return $sent;
    }

    /** @return array{in_app: bool, push: bool, email: bool} */
    public function preference(User $user, string $type): array
    {
        $p = NotificationPreference::where('user_id', $user->id)->where('type', $type)->first();

        return $p === null
            ? ['in_app' => true, 'push' => true, 'email' => false]
            : ['in_app' => $p->in_app, 'push' => $p->push, 'email' => $p->email];
    }
}
