<?php

declare(strict_types=1);

namespace App\Enums\Concerns;

use App\Exceptions\InvalidStateTransitionException;

/**
 * Transition rules for lifecycle enums. Actions call assertTransitionTo() before changing a status.
 */
trait HasTransitions
{
    /**
     * @return list<self>
     */
    abstract public function allowedTransitions(): array;

    /**
     * The record this status belongs to, as shown in error messages.
     */
    abstract public static function subject(): string;

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    /**
     * @throws InvalidStateTransitionException
     */
    public function assertTransitionTo(self $next): void
    {
        if (! $this->canTransitionTo($next)) {
            throw InvalidStateTransitionException::between(self::subject(), $this->value, $next->value);
        }
    }
}
