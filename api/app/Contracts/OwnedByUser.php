<?php

namespace App\Contracts;

use App\Models\User;

/** Sumber daya yang bisa dimiliki pengguna tertentu (untuk sel izin "hanya milik sendiri"). */
interface OwnedByUser
{
    public function isOwnedBy(User $user): bool;
}
