<?php

namespace App\Broadcasting;

use App\Models\User;

class MechanicOrdersChannel
{
    public function join(User $user, int $userId): bool
    {
        return ! $user->isRevoked() && $user->id === $userId;
    }
}
