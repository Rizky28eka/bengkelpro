<?php

namespace Database\Factories;

use App\Models\CatalogItem;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CatalogItem> */
class CatalogItemFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'type' => 'part',
            'name' => 'Oli mesin 1L',
            'sku' => fake()->unique()->bothify('SKU-####'),
            'price' => 60000,
            'stock' => 10,
            'reorder_point' => 3,
        ];
    }

    public function service(): static
    {
        return $this->state(['type' => 'service', 'name' => 'Servis ringan', 'stock' => 0, 'price' => 75000]);
    }
}
