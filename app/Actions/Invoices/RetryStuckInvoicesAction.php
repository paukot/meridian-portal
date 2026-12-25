<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Enums\InvoiceStatus;
use App\Jobs\GenerateInvoicePdfJob;
use App\Models\Invoice;

class RetryStuckInvoicesAction
{
    /**
     * Far beyond the time the job's three attempts take.
     */
    private const int STUCK_AFTER_MINUTES = 15;

    /**
     * Queue the PDF job again for invoices whose attempts all failed or never ran. Running the job
     * twice is safe, so one that is only waiting in a long queue does no harm.
     */
    public function execute(): int
    {
        $invoices = Invoice::query()
            ->where('status', InvoiceStatus::Generating)
            ->where('created_at', '<', now()->subMinutes(self::STUCK_AFTER_MINUTES))
            ->get();

        foreach ($invoices as $invoice) {
            GenerateInvoicePdfJob::dispatch($invoice);
        }

        return $invoices->count();
    }
}
