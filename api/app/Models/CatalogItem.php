<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\CatalogItemFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CatalogItem extends Model
{
    /** @use HasFactory<CatalogItemFactory> */
    use BelongsToOrganization, HasFactory;

    protected $fillable = ['type', 'name', 'sku', 'price', 'stock', 'reorder_point', 'active', 'warranty_days', 'warranty_km'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function isPart(): bool
    {
        return $this->type === OrderItem::PART;
    }
}
