<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected static ?string $password;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => null,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password-uji-123'),
            'organization_id' => Organization::factory(),
            'remember_token' => null,
        ];
    }

    public function role(Role $role): static
    {
        return $this->afterMaking(fn (User $u) => $u->role = $role)
            ->state([]);
    }

    public function inOrganization(Organization $org): static
    {
        return $this->state(['organization_id' => $org->id]);
    }
}
