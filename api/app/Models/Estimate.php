<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Estimasi biaya yang dikirim ke pelanggan. Hanya hash token yang disimpan.
 *
 * @property Carbon $expires_at
 * @property ?Carbon $responded_at
 * @property ?Carbon $revoked_at
 */
class Estimate extends Model
{
    use BelongsToOrganization;

    protected $table = 'work_order_estimates';

    protected $fillable = ['work_order_id', 'version', 'token_hash', 'expires_at'];

    /** @var list<string> */
    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'responded_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** @return HasMany<EstimateItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(EstimateItem::class, 'work_order_estimate_id')->orderBy('id');
    }

    /** @return BelongsTo<WorkOrder, $this> */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
