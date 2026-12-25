<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasTransitions;

enum InvoiceStatus: string
{
    use HasTransitions;

    case Generating = 'generating';
    case Issued = 'issued';
    case Overdue = 'overdue';
    case Paid = 'paid';
    case Void = 'void';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Generating => [self::Issued, self::Void],
            self::Issued => [self::Paid, self::Overdue, self::Void],
            self::Overdue => [self::Paid, self::Void],
            self::Paid, self::Void => [],
        };
    }

    /**
     * What a company still owes, including invoices whose PDF is not ready.
     *
     * @return list<self>
     */
    public static function unpaid(): array
    {
        return [self::Generating, self::Issued, self::Overdue];
    }

    public static function subject(): string
    {
        return 'invoice';
    }
}
