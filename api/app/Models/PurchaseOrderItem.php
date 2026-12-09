<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $quantity
 * @property int $unit_cost
 */
class PurchaseOrderItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['catalog_item_id', 'quantity', 'unit_cost'];

    /** @return BelongsTo<CatalogItem, $this> */
    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class);
    }
}
