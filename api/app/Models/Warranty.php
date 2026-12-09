<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $valid_until_date
 * @property ?int $valid_until_odometer
 */
class Warranty extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['vehicle_id', 'work_order_id', 'order_item_id', 'name', 'valid_until_date', 'valid_until_odometer'];

    protected function casts(): array
    {
        return ['valid_until_date' => 'date:Y-m-d'];
    }

    /** @return HasOne<WarrantyClaim, $this> */
    public function claim(): HasOne
    {
        return $this->hasOne(WarrantyClaim::class);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** claimed | expired | active */
    public function status(): string
    {
        if ($this->claim !== null) {
            return 'claimed';
        }

        return $this->valid_until_date->lt(today()) ? 'expired' : 'active';
    }
}
