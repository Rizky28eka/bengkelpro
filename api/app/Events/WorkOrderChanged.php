<?php

namespace App\Events;

use App\Models\WorkOrder;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Hanya memberi tahu "order ini berubah"; klien memuat ulang lewat API sehingga izin tetap ditegakkan.
 * ShouldRescue: server siaran yang mati tidak boleh menggagalkan permintaan.
 */
class WorkOrderChanged implements ShouldBroadcast, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable;

    public function __construct(private int $id, private string $status, private int $organizationId, private ?int $mechanicId, private ?int $previousMechanicId = null) {}

    public static function from(WorkOrder $order): self
    {
        return new self($order->id, $order->status->value, $order->organization_id, $order->mechanic_id, $order->getOriginal('mechanic_id'));
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel("organization.{$this->organizationId}.orders")];
        foreach (array_unique(array_filter([$this->mechanicId, $this->previousMechanicId])) as $mechanic) {
            $channels[] = new PrivateChannel("mechanic.{$mechanic}.orders");
        }

        return $channels;
    }

    /** @return array{id: int, status: string} */
    public function broadcastWith(): array
    {
        return ['id' => $this->id, 'status' => $this->status];
    }
}
