<?php

declare(strict_types=1);

namespace App\Exceptions;

class CurrencyMismatchException extends BusinessRuleException
{
    public function __construct(public readonly string $companyCurrency, public readonly string $vendorCurrency)
    {
        parent::__construct("This vendor bills in {$vendorCurrency}, but your company trades in {$companyCurrency}.");
    }

    public function details(): array
    {
        return [
            'company_currency' => $this->companyCurrency,
            'vendor_currency' => $this->vendorCurrency,
        ];
    }

    public function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'currency_mismatch';
    }
}
