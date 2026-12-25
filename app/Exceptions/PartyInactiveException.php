<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * A deactivated company or vendor cannot take on new business.
 */
class PartyInactiveException extends BusinessRuleException
{
    public function __construct(string $name)
    {
        parent::__construct("{$name} is not active, so new quotes and orders are blocked.");
    }

    public function status(): int
    {
        return 422;
    }

    public function errorCode(): string
    {
        return 'party_inactive';
    }
}
