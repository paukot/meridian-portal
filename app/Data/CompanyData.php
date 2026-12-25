<?php

declare(strict_types=1);

namespace App\Data;

readonly class CompanyData
{
    /**
     * @param  array{street: string, city: string, postal_code: string, country: string}  $billingAddress
     */
    public function __construct(
        public string $name,
        public string $taxId,
        public string $currency,
        public int $creditLimitCents,
        public bool $autoApproveWithinCredit,
        public array $billingAddress,
        public bool $isActive,
    ) {}
}
