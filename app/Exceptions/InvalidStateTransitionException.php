<?php

declare(strict_types=1);

namespace App\Exceptions;

class InvalidStateTransitionException extends BusinessRuleException
{
    public static function between(string $subject, string $from, string $to): self
    {
        return new self("Cannot transition {$subject} from \"{$from}\" to \"{$to}\".");
    }

    public function status(): int
    {
        return 409;
    }

    public function errorCode(): string
    {
        return 'invalid_state_transition';
    }
}
