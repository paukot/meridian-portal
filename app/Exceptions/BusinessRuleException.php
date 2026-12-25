<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * An expected refusal, such as too little stock. Rendered to the user in bootstrap/app.php and
 * never reported to the error log.
 */
abstract class BusinessRuleException extends RuntimeException
{
    abstract public function status(): int;

    /**
     * Stable machine-readable code for API clients.
     */
    abstract public function errorCode(): string;

    /**
     * Extra fields for the JSON payload.
     *
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return [];
    }
}
