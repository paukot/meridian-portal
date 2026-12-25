<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PricingSource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'product_id' => fn (array $attributes) => Product::factory()->state([
                'vendor_id' => Order::query()->whereKey($attributes['order_id'])->value('vendor_id'),
            ]),
            'sku_snapshot' => fn (array $attributes) => Product::query()->whereKey($attributes['product_id'])->value('sku'),
            'name_snapshot' => fn (array $attributes) => Product::query()->whereKey($attributes['product_id'])->value('name'),
            'quantity' => 1,
            'fulfilled_quantity' => 0,
            'unit_price_cents' => 10_000,
            'pricing_source' => PricingSource::Base,
            'applied_rule_id' => null,
            'line_total_cents' => fn (array $attributes) => $attributes['quantity'] * $attributes['unit_price_cents'],
        ];
    }
}
