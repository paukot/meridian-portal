<?php

declare(strict_types=1);

namespace App\Data;

readonly class QuoteDraftData
{
    /**
     * @param  array<int, int>  $quantities  Keyed by product ID.
     */
    public function __construct(
        public array $quantities,
        public ?string $notes,
    ) {}
}
