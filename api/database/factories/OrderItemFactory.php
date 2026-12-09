<?php

namespace Database\Factories;

use App\Models\OrderItem;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<OrderItem> */
class OrderItemFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'work_order_id' => WorkOrder::factory(),
            'type' => OrderItem::SERVICE,
            'name' => 'Ganti oli',
            'quantity' => 1,
            'unit_price' => 50000,
        ];
    }
}
