<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\IdempotencyKey;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('idempotency:prune')]
#[Description('Delete stored responses that are no longer replayed')]
class PruneIdempotencyKeysCommand extends Command
{
    public function handle(): int
    {
        $deleted = IdempotencyKey::query()->where('expires_at', '<=', now())->delete();
        $this->info("Deleted {$deleted} idempotency keys.");

        return self::SUCCESS;
    }
}
