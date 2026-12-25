<?php

declare(strict_types=1);

namespace App\Exceptions;

class MissingIdempotencyKeyException extends BusinessRuleException
{
    public function __construct()
    {
        parent::__construct('Send an Idempotency-Key header of 1 to 128 visible ASCII characters.');
    }

    public function status(): int
    {
        return 400;
    }

    public function errorCode(): string
    {
        return 'missing_idempotency_key';
    }
}
