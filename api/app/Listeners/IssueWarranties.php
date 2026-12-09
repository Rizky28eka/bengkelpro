<?php

namespace App\Listeners;

use App\Events\WorkOrderCompleted;
use App\Models\CatalogItem;
use App\Models\Reminder;
use App\Models\Warranty;

/** Item dari katalog yang punya masa garansi mendapat garansi saat order selesai, plus pengingat H-7. */
class IssueWarranties
{
    public function handle(WorkOrderCompleted $event): void
    {
        $order = $event->order;
        foreach ($order->items()->whereNotNull('catalog_item_id')->get() as $item) {
            $catalog = CatalogItem::find($item->catalog_item_id);
            if ($catalog === null || ! $catalog->warranty_days || Warranty::where('order_item_id', $item->id)->exists()) {
                continue;
            }
            $warranty = new Warranty([
                'vehicle_id' => $order->vehicle_id,
                'work_order_id' => $order->id,
                'order_item_id' => $item->id,
                'name' => $item->name,
                'valid_until_date' => today()->addDays($catalog->warranty_days),
                'valid_until_odometer' => $catalog->warranty_km ? $order->odometer_in_km + $catalog->warranty_km : null,
            ]);
            $warranty->organization_id = $order->organization_id;
            $warranty->save();

            $reminder = new Reminder(['vehicle_id' => $order->vehicle_id, 'due_date' => $warranty->valid_until_date, 'note' => "Garansi {$item->name} segera berakhir"]);
            $reminder->forceFill(['organization_id' => $order->organization_id, 'kind' => 'warranty', 'warranty_id' => $warranty->id])->save();
        }
    }
}
