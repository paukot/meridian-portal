<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PriceListItem>
 */
class PriceListItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'price_list_id' => PriceList::factory(),
            'product_id' => fn (array $attributes) => Product::factory()->state([
                'vendor_id' => PriceList::query()->whereKey($attributes['price_list_id'])->value('vendor_id'),
            ]),
            'unit_price_cents' => 8_200,
        ];
    }
}
