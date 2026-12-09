<?php

namespace Database\Factories;

use App\Models\Reminder;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Reminder> */
class ReminderFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'organization_id' => fn (array $a) => Vehicle::withoutGlobalScopes()->find($a['vehicle_id'])->organization_id,
            'due_date' => now()->addMonths(3)->toDateString(),
            'note' => 'Ganti oli mesin',
        ];
    }
}
