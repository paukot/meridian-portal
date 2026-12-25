<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Company;
use App\Models\PriceList;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PriceList>
 */
class PriceListFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vendor_id' => Vendor::factory(),
            'company_id' => Company::factory(),
            'name' => fake()->words(2, true),
            'valid_from' => now()->subDay(),
            'valid_until' => null,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state([
            'is_active' => false,
        ]);
    }

    public function ended(): static
    {
        return $this->state([
            'valid_from' => now()->subMonth(),
            'valid_until' => now()->subDay(),
        ]);
    }

    public function upcoming(): static
    {
        return $this->state([
            'valid_from' => now()->addDay(),
        ]);
    }
}
