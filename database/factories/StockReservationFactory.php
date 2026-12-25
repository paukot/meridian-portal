<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ReservationStatus;
use App\Models\OrderItem;
use App\Models\StockReservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Creates an active hold for the whole order line.
 *
 * @extends Factory<StockReservation>
 */
class StockReservationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_item_id' => OrderItem::factory(),
            'order_id' => fn (array $attributes) => OrderItem::query()->whereKey($attributes['order_item_id'])->value('order_id'),
            'product_id' => fn (array $attributes) => OrderItem::query()->whereKey($attributes['order_item_id'])->value('product_id'),
            'quantity' => fn (array $attributes) => OrderItem::query()->whereKey($attributes['order_item_id'])->value('quantity'),
            'consumed_quantity' => 0,
            'status' => ReservationStatus::Active,
            'expires_at' => now()->addMinutes(30),
        ];
    }

    public function committed(): static
    {
        return $this->state([
            'status' => ReservationStatus::Committed,
            'expires_at' => null,
        ]);
    }

    public function consumed(): static
    {
        return $this->state([
            'consumed_quantity' => fn (array $attributes) => $attributes['quantity'],
            'status' => ReservationStatus::Consumed,
            'expires_at' => null,
        ]);
    }

    public function released(): static
    {
        return $this->state([
            'status' => ReservationStatus::Released,
            'expires_at' => null,
        ]);
    }

    public function expired(): static
    {
        return $this->state([
            'status' => ReservationStatus::Expired,
            'expires_at' => now()->subMinute(),
        ]);
    }
}
