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
}
