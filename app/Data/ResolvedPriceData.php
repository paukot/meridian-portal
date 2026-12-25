<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\PricingSource;

readonly class ResolvedPriceData
{
    public function __construct(
        public int $unitPriceCents,
        public PricingSource $source,
        public ?int $appliedRuleId,
        public string $currency,
    ) {}

    /**
     * The shape pages use to show the price from a quantity upwards.
     *
     * @return array{min_quantity: int, unit_price_cents: int, source: string}
     */
    public function toPriceBreak(int $minQuantity): array
    {
        return [
            'min_quantity' => $minQuantity,
            'unit_price_cents' => $this->unitPriceCents,
            'source' => $this->source->value,
        ];
    }
}
