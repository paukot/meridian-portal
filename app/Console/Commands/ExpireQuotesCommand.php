<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Quotes\ExpireQuotesAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('quotes:expire')]
#[Description('Expire approved quotes whose validity has ended')]
class ExpireQuotesCommand extends Command
{
    public function handle(ExpireQuotesAction $action): int
    {
        $this->info("Expired {$action->execute()} quotes.");

        return self::SUCCESS;
    }
}
