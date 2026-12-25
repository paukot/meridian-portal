<?php

declare(strict_types=1);

namespace App\Data;

readonly class CsvRow
{
    /**
     * @param  string  $sku  Uppercase and trimmed, like the SKUs in the catalog.
     */
    public function __construct(
        public int $number,
        public string $sku,
        public string $quantity,
        public ?string $notes,
    ) {}
}
