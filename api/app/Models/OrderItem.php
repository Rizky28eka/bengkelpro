<?php

namespace App\Models;

use Database\Factories\OrderItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    /** @use HasFactory<OrderItemFactory> */
    use HasFactory;

    public const SERVICE = 'service';

    public const PART = 'part';

    protected $fillable = ['work_order_id', 'catalog_item_id', 'type', 'name', 'quantity', 'unit_price'];

    /** @return BelongsTo<WorkOrder, $this> */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function subtotal(): int
    {
        return $this->quantity * $this->unit_price;
    }
}
