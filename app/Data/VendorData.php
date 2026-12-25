<?php

declare(strict_types=1);

namespace App\Data;

readonly class VendorData
{
    /**
     * @param  array{street: string, city: string, postal_code: string, country: string}  $billingAddress
     */
    public function __construct(
        public string $name,
        public string $slug,
        public string $taxId,
        public string $currency,
        public int $taxRateBps,
        public int $paymentTermsDays,
        public array $billingAddress,
        public bool $isActive,
    ) {}
}
