<?php

namespace App\Listeners;

use App\Enums\Role;
use App\Events\WorkOrderCompleted;
use App\Models\User;
use App\Services\Notifier;

/** Kasir dan pemilik tahu kendaraan siap diambil; pelanggan yang akunnya tertaut juga. */
class NotifyOrderDone
{
    public function __construct(private Notifier $notifier) {}

    public function handle(WorkOrderCompleted $event): void
    {
        $order = $event->order->loadMissing(['vehicle', 'customer']);
        $plate = $order->vehicle->plate;
        $staff = User::withoutGlobalScopes()->where('organization_id', $order->organization_id)
            ->whereIn('role', [Role::Owner->value, Role::Cashier->value])->whereNull('revoked_at')->get();
        $this->notifier->send($staff, 'order_done', "Kendaraan $plate selesai", "Order {$order->number} siap diambil.", "/order/{$order->id}");

        $owner = $order->customer->user_id === null ? null : User::withoutGlobalScopes()->find($order->customer->user_id);
        if ($owner !== null) {
            $this->notifier->send([$owner], 'order_done', "Kendaraan $plate sudah selesai", 'Silakan ambil di bengkel.', "/kendaraan/{$order->vehicle_id}");
        }
    }
}
