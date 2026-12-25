<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vendor_id' => Vendor::factory(),
            'sku' => fake()->unique()->bothify('SKU-????-####'),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'base_price_cents' => 10_000,
            'currency' => 'USD',
            'stock_on_hand' => 100,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state([
            'is_active' => false,
        ]);
    }

    public function stock(int $onHand): static
    {
        return $this->state([
            'stock_on_hand' => $onHand,
        ]);
    }
}
