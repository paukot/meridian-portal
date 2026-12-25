<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Data\StockShortageData;

class InsufficientStockException extends BusinessRuleException
{
    /**
     * @param  list<StockShortageData>  $shortages
     */
    public function __construct(public readonly array $shortages)
    {
        parent::__construct('Insufficient stock for one or more requested items.');
    }

    public function details(): array
    {
        return [
            'shortages' => array_map(fn (StockShortageData $shortage): array => $shortage->toArray(), $this->shortages),
        ];
    }

    public function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'insufficient_stock';
    }
}
