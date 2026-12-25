<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Enums\InvoiceStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Invoice;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class MarkInvoicePaidAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Record the payment, which frees the company's credit.
     *
     * @throws InvalidStateTransitionException when the invoice is not issued, already paid or void.
     */
    public function execute(User $actor, Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($actor, $invoice): Invoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $oldStatus = $invoice->status;
            $oldStatus->assertTransitionTo(InvoiceStatus::Paid);

            $invoice->update(['status' => InvoiceStatus::Paid, 'paid_at' => now()]);

            $this->auditLogger->record(
                'invoice.marked_paid',
                $invoice,
                $actor,
                ['status' => $oldStatus->value],
                ['status' => InvoiceStatus::Paid->value],
            );

            return $invoice;
        });
    }
}
