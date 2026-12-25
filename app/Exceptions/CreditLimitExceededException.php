<?php

declare(strict_types=1);

namespace App\Exceptions;

class CreditLimitExceededException extends BusinessRuleException
{
    public function __construct(
        public readonly int $creditLimitCents,
        public readonly int $currentExposureCents,
        public readonly int $requestedCents,
    ) {
        parent::__construct('Direct order exceeds company credit limit. Submit a quote for vendor approval.');
    }

    public function details(): array
    {
        return [
            'credit_limit_cents' => $this->creditLimitCents,
            'current_exposure_cents' => $this->currentExposureCents,
            'requested_cents' => $this->requestedCents,
            'available_credit_cents' => max(0, $this->creditLimitCents - $this->currentExposureCents),
        ];
    }

    public function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'credit_limit_exceeded';
    }
}
