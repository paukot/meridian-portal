<?php

declare(strict_types=1);

namespace App\Data;

readonly class ShipmentData
{
    /**
     * @param  array<int, int>  $quantities  Keyed by order item ID.
     */
    public function __construct(
        public array $quantities,
        public ?string $carrier,
        public ?string $trackingNumber,
        public ?string $notes,
    ) {}
}
