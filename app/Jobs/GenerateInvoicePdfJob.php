<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Contracts\InvoicePdfRenderer;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Services\AuditLogger;
use App\Services\PortalNotifier;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

#[Queue('invoices')]
#[Tries(3)]
#[Backoff([10, 30, 60])]
#[Timeout(60)]
class GenerateInvoicePdfJob implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly Invoice $invoice) {}

    /**
     * Render the PDF without holding a lock, then issue the invoice unless it was voided meanwhile.
     */
    public function handle(InvoicePdfRenderer $renderer, AuditLogger $auditLogger, PortalNotifier $notifier): void
    {
        $draft = Invoice::query()->with('vendor')->findOrFail($this->invoice->id);

        if ($draft->status !== InvoiceStatus::Generating) {
            return;
        }

        // The PDF prints both dates, so they are set before rendering.
        $draft->issued_at = now();
        $draft->due_at = now()->addDays($draft->vendor->default_payment_terms_days);

        $path = "invoices/{$draft->vendor_id}/{$draft->invoice_number}.pdf";

        if (! Storage::disk('local')->put($path, $renderer->render($draft))) {
            throw new RuntimeException("Could not store the PDF of invoice {$draft->invoice_number}.");
        }

        $storedPath = DB::transaction(function () use ($draft, $path, $auditLogger, $notifier): ?string {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($draft->id);

            if ($invoice->status !== InvoiceStatus::Generating) {
                return $invoice->pdf_path;
            }

            $invoice->update([
                'status' => InvoiceStatus::Issued,
                'pdf_path' => $path,
                'issued_at' => $draft->issued_at,
                'due_at' => $draft->due_at,
            ]);
            $auditLogger->record(
                'invoice.issued',
                $invoice,
                oldValues: ['status' => InvoiceStatus::Generating->value],
                newValues: ['status' => InvoiceStatus::Issued->value, 'due_at' => $invoice->due_at?->toIso8601String()],
            );
            $notifier->invoiceIssued($invoice);

            return $path;
        });

        // A job that ran twice finds its own file in use and keeps it.
        if ($storedPath !== $path) {
            Storage::disk('local')->delete($path);
        }
    }
}
