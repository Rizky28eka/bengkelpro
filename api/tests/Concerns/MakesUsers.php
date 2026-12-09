<?php

namespace Tests\Concerns;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

trait MakesUsers
{
    protected function makeUser(Role $role, ?Organization $org = null): User
    {
        $user = User::factory()->inOrganization($org ?? Organization::factory()->create())->make();
        $user->role = $role;
        $user->save();

        return $user;
    }

    /** Bertindak sebagai pengguna dengan token akses (setara klien mobile). */
    protected function actAs(User $user): static
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user, ['access']);

        return $this;
    }
}
