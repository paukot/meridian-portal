<?php

declare(strict_types=1);

namespace App\Data;

/**
 * What a company owes or has committed to, against its credit limit (ADR-010).
 */
readonly class CreditExposureData
{
    /**
     * Null when the company has unlimited credit.
     */
    public ?int $availableCents;

    /**
     * @param  int  $limitCents  0 means unlimited.
     */
    public function __construct(
        public int $limitCents,
        public int $exposureCents,
    ) {
        $this->availableCents = $limitCents > 0 ? max(0, $limitCents - $exposureCents) : null;
    }

    public function allows(int $additionalCents): bool
    {
        return $this->limitCents === 0 || $this->exposureCents + $additionalCents <= $this->limitCents;
    }

    /**
     * @return array{limit_cents: int, exposure_cents: int, available_cents: int|null}
     */
    public function toArray(): array
    {
        return [
            'limit_cents' => $this->limitCents,
            'exposure_cents' => $this->exposureCents,
            'available_cents' => $this->availableCents,
        ];
    }
}
