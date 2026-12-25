<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\VolumeTier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VolumeTier>
 */
class VolumeTierFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'min_quantity' => 10,
            'discount_bps' => 1_000,
        ];
    }
}
