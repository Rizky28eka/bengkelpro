<?php

namespace App\Listeners;

use App\Contracts\CustomerMessenger;
use App\Events\WorkOrderCompleted;
use App\Exceptions\MessengerException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;

class NotifyVehicleReady implements ShouldQueue
{
    public function __construct(private CustomerMessenger $messenger) {}

    public function handle(WorkOrderCompleted $event): void
    {
        $order = $event->order->loadMissing(['customer', 'vehicle', 'organization']);
        $phone = $order->customer->phone;
        if ($phone === null) {
            return;
        }
        try {
            $this->messenger->send(
                $phone,
                "Kendaraan {$order->vehicle->plate} sudah selesai dikerjakan di {$order->organization->name}.",
                "order-done:{$order->id}",
                $order->organization_id,
            );
        } catch (MessengerException $e) {
            Log::warning('Notifikasi kendaraan selesai gagal', ['work_order_id' => $order->id, 'error' => $e->getMessage()]);
        }
    }
}
