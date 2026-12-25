<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Invoice;
use Illuminate\Support\Number;

class InvoiceOverdueNotification extends PortalNotification
{
    public function __construct(private readonly Invoice $invoice) {}

    protected function event(): string
    {
        return 'invoice.overdue';
    }

    protected function title(): string
    {
        return "Invoice {$this->invoice->invoice_number} is overdue";
    }

    protected function body(): string
    {
        return "{$this->invoice->company->name} owes ".Number::currency($this->invoice->total_cents / 100, $this->invoice->currency)." since {$this->invoice->due_at?->format('j M Y')}.";
    }

    protected function entity(): Invoice
    {
        return $this->invoice;
    }

    protected function actionUrl(): string
    {
        return route('invoices.show', $this->invoice, absolute: false);
    }
}
