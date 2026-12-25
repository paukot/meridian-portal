<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\OrderItem;
use App\Models\Shipment;
use App\Models\ShipmentItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShipmentItem>
 */
class ShipmentItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'shipment_id' => Shipment::factory(),
            'order_item_id' => fn (array $attributes) => OrderItem::factory()->state([
                'order_id' => Shipment::query()->whereKey($attributes['shipment_id'])->value('order_id'),
            ]),
            'quantity' => 1,
        ];
    }
}
