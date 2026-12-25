<?php

declare(strict_types=1);

namespace App\Data;

readonly class StockShortageData
{
    public function __construct(
        public int $productId,
        public string $sku,
        public int $requested,
        public int $available,
    ) {}

    /**
     * @return array{product_id: int, sku: string, requested: int, available: int}
     */
    public function toArray(): array
    {
        return [
            'product_id' => $this->productId,
            'sku' => $this->sku,
            'requested' => $this->requested,
            'available' => $this->available,
        ];
    }
}
