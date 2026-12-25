<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Enums\InvoiceStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Invoice;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class VoidInvoiceAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @throws InvalidStateTransitionException when the invoice is paid or already void.
     */
    public function execute(User $actor, Invoice $invoice, string $reason): Invoice
    {
        return DB::transaction(function () use ($actor, $invoice, $reason): Invoice {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $oldStatus = $invoice->status;
            $oldStatus->assertTransitionTo(InvoiceStatus::Void);

            $invoice->update(['status' => InvoiceStatus::Void, 'voided_at' => now(), 'void_reason' => $reason]);

            $this->auditLogger->record(
                'invoice.voided',
                $invoice,
                $actor,
                ['status' => $oldStatus->value],
                ['status' => InvoiceStatus::Void->value],
                ['reason' => $reason],
            );

            return $invoice;
        });
    }
}
