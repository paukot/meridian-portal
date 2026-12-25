<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Invoice;

interface InvoicePdfRenderer
{
    /**
     * @return string The PDF file's bytes.
     */
    public function render(Invoice $invoice): string;
}
