<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasTransitions;

enum ReservationStatus: string
{
    use HasTransitions;

    case Active = 'active';
    case Committed = 'committed';
    case Consumed = 'consumed';
    case Released = 'released';
    case Expired = 'expired';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Active => [self::Committed, self::Released, self::Expired],
            self::Committed => [self::Consumed, self::Released],
            self::Consumed, self::Released, self::Expired => [],
        };
    }

    public static function subject(): string
    {
        return 'stock reservation';
    }
}
