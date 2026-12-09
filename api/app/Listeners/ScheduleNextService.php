<?php

namespace App\Listeners;

use App\Events\WorkOrderCompleted;
use App\Models\Reminder;

/**
 * Pengingat servis berikutnya memakai interval bawaan. Pengingat otomatis lama ditutup; bila kasir sudah
 * membuat pengingat sendiri selama order ini berjalan, tidak dibuat yang kedua.
 */
class ScheduleNextService
{
    public function handle(WorkOrderCompleted $event): void
    {
        $order = $event->order;
        $open = Reminder::where('vehicle_id', $order->vehicle_id)->where('kind', 'service')->whereNull('done_at');
        (clone $open)->whereNotNull('work_order_id')->update(['done_at' => now()]);
        if ((clone $open)->whereNull('work_order_id')->where('created_at', '>=', $order->created_at)->exists()) {
            return;
        }

        $reminder = new Reminder([
            'vehicle_id' => $order->vehicle_id,
            'due_date' => today()->addDays(config('bengkelpro.reminder_interval_days')),
            'due_odometer_km' => $order->odometer_in_km + config('bengkelpro.reminder_interval_km'),
            'note' => 'Servis berkala',
        ]);
        $reminder->organization_id = $order->organization_id;
        $reminder->work_order_id = $order->id;
        $reminder->save();
    }
}
