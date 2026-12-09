<?php

namespace Database\Factories;

use App\Models\Vehicle;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkOrder> */
class WorkOrderFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'organization_id' => fn (array $a) => Vehicle::withoutGlobalScopes()->find($a['vehicle_id'])->organization_id,
            'customer_id' => fn (array $a) => Vehicle::withoutGlobalScopes()->find($a['vehicle_id'])->customer_id,
            'number' => 'WO-'.fake()->unique()->numerify('######'),
            'status' => 'pending',
            'complaint' => 'Mesin kasar',
            'odometer_in_km' => 10000,
        ];
    }
}
