<?php

namespace App\Models;

use App\Contracts\OwnedByUser;
use App\Enums\WorkOrderStatus;
use App\Events\WorkOrderChanged;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\WorkOrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property WorkOrderStatus $status
 * @property ?Carbon $completed_at
 * @property ?Carbon $picked_up_at
 */
class WorkOrder extends Model implements OwnedByUser
{
    /** @use HasFactory<WorkOrderFactory> */
    use BelongsToOrganization, HasFactory;

    protected $fillable = ['vehicle_id', 'customer_id', 'mechanic_id', 'number', 'status', 'complaint', 'odometer_in_km'];

    protected function casts(): array
    {
        return ['status' => WorkOrderStatus::class, 'completed_at' => 'datetime', 'picked_up_at' => 'datetime'];
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function mechanic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mechanic_id');
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    protected static function booted(): void
    {
        static::saved(fn (self $order) => event(WorkOrderChanged::from($order)));
        static::deleted(fn (self $order) => event(WorkOrderChanged::from($order)));
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Montir memiliki order yang ditugaskan kepadanya; pelanggan memiliki order kendaraannya. */
    public function isOwnedBy(User $user): bool
    {
        return $this->mechanic_id === $user->id || $this->customer->isOwnedBy($user);
    }
}
