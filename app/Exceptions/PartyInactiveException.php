<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * A deactivated company or vendor cannot take on new business. The message leaves out the name,
 * because a buyer can post the ID of a vendor that the catalog hides.
 */
class PartyInactiveException extends BusinessRuleException
{
    public function __construct()
    {
        parent::__construct('This company or vendor is not active, so new quotes and orders are blocked.');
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
