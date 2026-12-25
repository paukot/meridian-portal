<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Invoices\MarkOverdueInvoicesAction;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('invoices:mark-overdue')]
#[Description('Mark issued invoices whose due date has passed as overdue')]
class MarkOverdueInvoicesCommand extends Command
{
    public function handle(MarkOverdueInvoicesAction $action): int
    {
        $this->info("Marked {$action->execute()} invoices as overdue.");

        return self::SUCCESS;
    }
}
