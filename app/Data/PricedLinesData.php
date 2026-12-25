<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\PricingSource;

/**
 * Priced document lines and their totals, ready to be snapshotted.
 */
readonly class PricedLinesData
{
    /**
     * @param  list<array{product_id: int, sku_snapshot: string, name_snapshot: string, quantity: int, unit_price_cents: int, pricing_source: PricingSource, applied_rule_id: int|null, line_total_cents: int}>  $lines
     */
    public function __construct(
        public array $lines,
        public string $currency,
        public int $taxRateBps,
        public int $subtotalCents,
        public int $taxCents,
        public int $totalCents,
    ) {}

    /**
     * @return array{currency: string, tax_rate_bps: int, subtotal_cents: int, tax_cents: int, total_cents: int}
     */
    public function totals(): array
    {
        return [
            'currency' => $this->currency,
            'tax_rate_bps' => $this->taxRateBps,
            'subtotal_cents' => $this->subtotalCents,
            'tax_cents' => $this->taxCents,
            'total_cents' => $this->totalCents,
        ];
    }
}
