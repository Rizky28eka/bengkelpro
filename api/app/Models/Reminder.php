<?php

namespace App\Models;

use App\Contracts\OwnedByUser;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\ReminderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property ?Carbon $due_date
 * @property ?Carbon $done_at
 */
class Reminder extends Model implements OwnedByUser
{
    /** @use HasFactory<ReminderFactory> */
    use BelongsToOrganization, HasFactory;

    public const PENDING = 'pending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    /** @var array<string, string> */
    protected $attributes = ['status' => self::PENDING, 'kind' => 'service'];

    protected $fillable = ['vehicle_id', 'due_date', 'due_odometer_km', 'note'];

    protected function casts(): array
    {
        return ['due_date' => 'date:Y-m-d', 'sent_at' => 'datetime', 'dispatched_on' => 'date', 'done_at' => 'datetime'];
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->vehicle->isOwnedBy($user);
    }
}
