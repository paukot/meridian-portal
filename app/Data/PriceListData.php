<?php

declare(strict_types=1);

namespace App\Data;

use Carbon\CarbonImmutable;

readonly class PriceListData
{
    /**
     * @param  array<int, int>  $unitPrices  Unit price in cents, keyed by product ID.
     */
    public function __construct(
        public string $name,
        public CarbonImmutable $validFrom,
        public ?CarbonImmutable $validUntil,
        public bool $isActive,
        public array $unitPrices,
    ) {}
}
