<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Services\AuditLogger;
use App\Services\PortalNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class MarkOverdueInvoicesAction
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly PortalNotifier $notifier,
    ) {}

    /**
     * Mark unpaid invoices whose due date has passed. Each invoice gets its own short transaction,
     * so a failure keeps the invoices already done.
     *
     * @return int How many invoices became overdue.
     */
    public function execute(): int
    {
        $marked = 0;

        $this->dueInvoices()
            ->select('id')
            ->chunkById(200, function (iterable $invoices) use (&$marked): void {
                foreach ($invoices as $invoice) {
                    $marked += $this->markOverdue($invoice->id) ? 1 : 0;
                }
            });

        return $marked;
    }

    /**
     * Checks again under the lock, because the invoice may have been paid in the meantime.
     */
    private function markOverdue(int $invoiceId): bool
    {
        return DB::transaction(function () use ($invoiceId): bool {
            $invoice = $this->dueInvoices()->whereKey($invoiceId)->lockForUpdate()->first();

            if ($invoice === null) {
                return false;
            }

            $invoice->status->assertTransitionTo(InvoiceStatus::Overdue);
            $invoice->update(['status' => InvoiceStatus::Overdue]);

            $this->auditLogger->record(
                'invoice.marked_overdue',
                $invoice,
                oldValues: ['status' => InvoiceStatus::Issued->value],
                newValues: ['status' => InvoiceStatus::Overdue->value],
            );
            $this->notifier->invoiceOverdue($invoice);

            return true;
        });
    }

    /**
     * @return Builder<Invoice>
     */
    private function dueInvoices(): Builder
    {
        return Invoice::query()
            ->where('status', InvoiceStatus::Issued)
            ->where('due_at', '<', now());
    }
}
