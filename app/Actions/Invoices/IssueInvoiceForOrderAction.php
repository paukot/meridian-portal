<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Contracts\DocumentNumberGenerator;
use App\Enums\InvoiceStatus;
use App\Jobs\GenerateInvoicePdfJob;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;

class IssueInvoiceForOrderAction
{
    public function __construct(
        private readonly DocumentNumberGenerator $numbers,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Create the invoice of an order, waiting for its PDF. Call it inside the transaction that
     * confirms the order, so credit exposure counts the order exactly once (ADR-010).
     * The PDF job starts once that transaction commits.
     */
    public function createPending(User $actor, Order $order): Invoice
    {
        $invoice = Invoice::query()->create([
            'invoice_number' => $this->numbers->nextInvoiceNumber(),
            'status' => InvoiceStatus::Generating,
            'order_id' => $order->id,
            ...$order->only(['vendor_id', 'company_id', 'currency', 'tax_rate_bps', 'subtotal_cents', 'tax_cents', 'total_cents']),
        ]);

        $this->auditLogger->record('invoice.created', $invoice, $actor, null, [
            'invoice_number' => $invoice->invoice_number,
            'status' => $invoice->status->value,
            'total_cents' => $invoice->total_cents,
        ], ['order' => $order->number]);

        GenerateInvoicePdfJob::dispatch($invoice);

        return $invoice;
    }
}
