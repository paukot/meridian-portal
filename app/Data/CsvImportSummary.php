<?php

declare(strict_types=1);

namespace App\Data;

readonly class CsvImportSummary
{
    /**
     * @param  list<CsvChunk>  $chunks
     * @param  array<array-key, int>  $firstSeenRows  Row number by SKU. PHP turns all-digit SKUs into integer keys.
     */
    public function __construct(
        public string $delimiter,
        public int $rowCount,
        public array $chunks,
        public array $firstSeenRows,
    ) {}
}
