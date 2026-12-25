<?php

declare(strict_types=1);

namespace App\Exceptions;

class ProductUnavailableException extends BusinessRuleException
{
    public function __construct(public readonly string $sku)
    {
        parent::__construct("Product {$sku} is no longer available.");
    }

    public function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'product_unavailable';
    }

    public function details(): array
    {
        return ['sku' => $this->sku];
    }
}
