<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Invoices\RetryStuckInvoicesAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('invoices:retry-generation')]
#[Description('Queue the PDF job again for invoices stuck in generating')]
class RetryStuckInvoicesCommand extends Command
{
    public function handle(RetryStuckInvoicesAction $action): int
    {
        $this->info("Retried {$action->execute()} stuck invoices.");

        return self::SUCCESS;
    }
}
