<?php

declare(strict_types=1);

namespace App\Data;

readonly class ProductData
{
    public function __construct(
        public string $sku,
        public string $name,
        public ?string $description,
        public int $basePriceCents,
        public bool $isActive,
    ) {}
}
