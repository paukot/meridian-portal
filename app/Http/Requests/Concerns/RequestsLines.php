<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

use App\Data\RequestedLinesData;
use App\Models\Vendor;

/**
 * Products and quantities for a quote or an order of one vendor.
 */
trait RequestsLines
{
    /**
     * @return array<string, list<string>>
     */
    protected function lineRules(): array
    {
        return [
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'list', 'max:'.config()->integer('meridian.max_lines')],
            'items.*.product_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'between:1,1000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['items.required' => 'Add at least one product.'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'vendor_id' => 'vendor',
            'items.*.product_id' => 'product',
            'items.*.quantity' => 'quantity',
        ];
    }

    public function vendor(): Vendor
    {
        return Vendor::query()->findOrFail($this->integer('vendor_id'));
    }

    public function toData(): RequestedLinesData
    {
        /** @var list<array{product_id: int|string, quantity: int|string}> $items */
        $items = $this->validated('items');

        $quantities = [];

        foreach ($items as $item) {
            $quantities[(int) $item['product_id']] = (int) $item['quantity'];
        }

        return new RequestedLinesData(
            quantities: $quantities,
            notes: $this->filled('notes') ? $this->string('notes')->toString() : null,
        );
    }
}
