<?php

namespace App\Services;

use App\Models\User;

class TokenIssuer
{
    /** @return array{access_token: string, refresh_token: string, token_type: string, expires_in: int} */
    public function issue(User $user, string $device = 'api'): array
    {
        $access = $user->createToken("$device:access", ['access'], now()->addMinutes(config('bengkelpro.access_ttl_minutes')));
        $refresh = $user->createToken("$device:refresh", ['refresh'], now()->addDays(config('bengkelpro.refresh_ttl_days')));

        return [
            'access_token' => $access->plainTextToken,
            'refresh_token' => $refresh->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in' => config('bengkelpro.access_ttl_minutes') * 60,
        ];
    }
}
