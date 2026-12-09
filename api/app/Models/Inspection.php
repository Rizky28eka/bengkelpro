<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property ?Carbon $signed_at
 * @property ?string $signature_key
 */
class Inspection extends Model
{
    use BelongsToOrganization;

    public const CONDITIONS = ['baik', 'perhatian', 'rusak'];

    protected $fillable = ['work_order_id', 'inspector_id'];

    protected function casts(): array
    {
        return ['signed_at' => 'datetime'];
    }

    /** @return BelongsTo<WorkOrder, $this> */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /** @return HasMany<InspectionItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(InspectionItem::class)->orderBy('id');
    }

    public function isLocked(): bool
    {
        return $this->signed_at !== null;
    }
}
