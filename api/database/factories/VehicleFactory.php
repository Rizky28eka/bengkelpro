<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vehicle> */
class VehicleFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'organization_id' => fn (array $a) => Customer::withoutGlobalScopes()->find($a['customer_id'])->organization_id,
            'plate' => 'B '.fake()->unique()->numerify('####').' '.fake()->lexify('??'),
            'brand' => fake()->randomElement(['Honda', 'Yamaha', 'Toyota', 'Suzuki']),
            'model' => fake()->randomElement(['Beat', 'NMAX', 'Avanza', 'Ertiga']),
            'last_odometer_km' => fake()->numberBetween(1000, 60000),
        ];
    }
}
