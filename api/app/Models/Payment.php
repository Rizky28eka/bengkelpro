<?php

namespace App\Models;

use App\Contracts\OwnedByUser;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property bool $is_deposit
 * @property Carbon $paid_at
 * @property ?Carbon $voided_at
 */
class Payment extends Model implements OwnedByUser
{
    /** @use HasFactory<PaymentFactory> */
    use BelongsToOrganization, HasFactory;

    /** Urusan internal, tidak dikirim ke klien. @var list<string> */
    protected $hidden = ['idempotency_key'];

    protected $fillable = ['work_order_id', 'received_by', 'method', 'amount', 'is_deposit', 'paid_at'];

    protected function casts(): array
    {
        return ['is_deposit' => 'boolean', 'paid_at' => 'datetime', 'voided_at' => 'datetime'];
    }

    /** @return BelongsTo<WorkOrder, $this> */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->workOrder->customer->isOwnedBy($user);
    }
}
