<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\WorkOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Payment> */
class PaymentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'work_order_id' => WorkOrder::factory(),
            'organization_id' => fn (array $a) => WorkOrder::withoutGlobalScopes()->find($a['work_order_id'])->organization_id,
            'method' => 'cash',
            'amount' => 50000,
            'is_deposit' => false,
            'paid_at' => now(),
        ];
    }
}
