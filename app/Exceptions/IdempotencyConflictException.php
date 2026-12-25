<?php

declare(strict_types=1);

namespace App\Exceptions;

class IdempotencyConflictException extends BusinessRuleException
{
    private function __construct(private readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public static function inProgress(): self
    {
        return new self('idempotency_in_progress', 'A request with this idempotency key is still being processed.');
    }

    public static function payloadMismatch(): self
    {
        return new self(
            'idempotency_payload_mismatch',
            'Idempotency key was already used with a different request payload.',
        );
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function status(): int
    {
        return 409;
    }
}
