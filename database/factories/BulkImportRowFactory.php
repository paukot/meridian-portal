<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BulkImportRowStatus;
use App\Models\BulkImport;
use App\Models\BulkImportRow;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BulkImportRow>
 */
class BulkImportRowFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bulk_import_id' => BulkImport::factory(),
            'row_number' => fake()->unique()->numberBetween(2, 5_000),
            'resolved_product_id' => fn (array $attributes) => Product::factory()->state([
                'vendor_id' => BulkImport::query()->whereKey($attributes['bulk_import_id'])->value('vendor_id'),
            ]),
            'raw_sku' => fn (array $attributes) => Product::query()->whereKey($attributes['resolved_product_id'])->value('sku'),
            'raw_quantity' => '5',
            'raw_notes' => null,
            'parsed_quantity' => 5,
            'status' => BulkImportRowStatus::Valid,
            'error_message' => null,
        ];
    }

    public function invalid(): static
    {
        return $this->state([
            'resolved_product_id' => null,
            'raw_sku' => 'UNKNOWN-SKU',
            'parsed_quantity' => null,
            'status' => BulkImportRowStatus::Invalid,
            'error_message' => 'Unknown SKU',
        ]);
    }
}
