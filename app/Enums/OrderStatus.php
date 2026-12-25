<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasTransitions;

enum OrderStatus: string
{
    use HasTransitions;

    case PendingConfirmation = 'pending_confirmation';
    case Confirmed = 'confirmed';
    case PartiallyFulfilled = 'partially_fulfilled';
    case Fulfilled = 'fulfilled';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::PendingConfirmation => [self::Confirmed, self::Cancelled, self::Expired],
            self::Confirmed => [self::PartiallyFulfilled, self::Fulfilled, self::Cancelled],
            self::PartiallyFulfilled => [self::Fulfilled],
            self::Fulfilled, self::Cancelled, self::Expired => [],
        };
    }

    public static function subject(): string
    {
        return 'order';
    }
}
