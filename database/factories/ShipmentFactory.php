<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Order;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shipment>
 */
class ShipmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fake()->unique()->numerify('SHP-FAKE-######'),
            'order_id' => Order::factory()->partiallyFulfilled(),
            'vendor_id' => fn (array $attributes) => Order::query()->whereKey($attributes['order_id'])->value('vendor_id'),
            'shipped_by' => fn (array $attributes) => User::factory()->vendorManager()->state(['vendor_id' => $attributes['vendor_id']]),
            'carrier' => 'UPS',
            'tracking_number' => fake()->numerify('1Z##########'),
            'shipped_at' => now(),
        ];
    }
}
