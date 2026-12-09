<?php

namespace App\Jobs;

use App\Contracts\CustomerMessenger;
use App\Exceptions\MessengerException;
use App\Models\Reminder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendReminder implements ShouldQueue
{
    use Queueable;

    /** `$scheduled`: dari penjadwal; dilewati bila hari itu sudah terkirim (mis. dikirim manual lebih dulu). */
    public function __construct(public int $reminderId, public string $scheduledDate, public bool $scheduled = false) {}

    public function handle(CustomerMessenger $messenger): void
    {
        $reminder = Reminder::with('vehicle.customer', 'organization')->find($this->reminderId);
        if ($reminder === null || $reminder->done_at !== null) {
            return;
        }
        if ($this->scheduled && $reminder->status === Reminder::SENT) {
            return;
        }
        $phone = $reminder->vehicle->customer->phone;
        try {
            if ($phone === null) {
                throw new MessengerException('Pelanggan belum punya nomor telepon.');
            }
            $messenger->send(
                $phone,
                "Pengingat servis {$reminder->vehicle->plate}: {$reminder->note}. Hubungi {$reminder->organization->name}.",
                "reminder:{$reminder->id}:{$this->scheduledDate}",
                $reminder->organization_id,
            );
            $reminder->forceFill(['status' => Reminder::SENT, 'sent_at' => now(), 'last_error' => null])->save();
        } catch (MessengerException $e) {
            // tidak dilempar ulang: kegagalan satu pesan tidak boleh menahan antrean
            $reminder->forceFill(['status' => Reminder::FAILED, 'last_error' => mb_substr($e->getMessage(), 0, 200)])->save();
        }
    }
}
