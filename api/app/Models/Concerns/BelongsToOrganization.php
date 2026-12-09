<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pemisahan data per organisasi di lapisan akses data:
 * kueri otomatis dibatasi ke organisasi pengguna yang masuk, dan model baru
 * otomatis mewarisi organisasinya.
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope(new OrganizationScope);
        static::creating(function ($model) {
            if ($model->organization_id === null && auth()->check()) {
                $model->organization_id = auth()->user()->organization_id;
            }
        });
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
