<?php

namespace App\Models;

use App\Contracts\OwnedByUser;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehicle extends Model implements OwnedByUser
{
    /** @use HasFactory<VehicleFactory> */
    use BelongsToOrganization, HasFactory;

    protected $fillable = ['customer_id', 'plate', 'brand', 'model', 'last_odometer_km'];

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<WorkOrder, $this> */
    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->customer->isOwnedBy($user);
    }
}
