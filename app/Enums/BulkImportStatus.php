<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasTransitions;

enum BulkImportStatus: string
{
    use HasTransitions;

    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case CompletedWithWarnings = 'completed_with_warnings';
    case Failed = 'failed';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Processing, self::Failed],
            self::Processing => [self::Completed, self::CompletedWithWarnings, self::Failed],
            self::Completed, self::CompletedWithWarnings, self::Failed => [],
        };
    }

    public static function subject(): string
    {
        return 'bulk import';
    }
}
