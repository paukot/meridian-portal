<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Invoice;
use Illuminate\Support\Number;

class InvoiceIssuedNotification extends PortalNotification
{
    public function __construct(private readonly Invoice $invoice) {}

    protected function event(): string
    {
        return 'invoice.issued';
    }

    protected function title(): string
    {
        return "Invoice {$this->invoice->invoice_number} issued";
    }

    protected function body(): string
    {
        return Number::currency($this->invoice->total_cents / 100, $this->invoice->currency)." is due by {$this->invoice->due_at?->format('j M Y')}.";
    }

    protected function entity(): Invoice
    {
        return $this->invoice;
    }

    protected function actionUrl(): string
    {
        return route('invoices.show', $this->invoice, absolute: false);
    }

    protected function downloadUrl(): string
    {
        return route('invoices.download', $this->invoice, absolute: false);
    }
}
