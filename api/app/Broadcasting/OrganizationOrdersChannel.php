<?php

namespace App\Broadcasting;

use App\Enums\Role;
use App\Models\User;

class OrganizationOrdersChannel
{
    public function join(User $user, int $organizationId): bool
    {
        return ! $user->isRevoked() && $user->organization_id === $organizationId && $user->hasRole(Role::Owner, Role::Cashier);
    }
}
