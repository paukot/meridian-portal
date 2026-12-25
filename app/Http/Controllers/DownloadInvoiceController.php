<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\InvalidStateTransitionException;
use App\Models\Invoice;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadInvoiceController extends Controller
{
    public function __invoke(Invoice $invoice): StreamedResponse
    {
        Gate::authorize('download', $invoice);

        if ($invoice->pdf_path === null || ! Storage::disk('local')->exists($invoice->pdf_path)) {
            throw new InvalidStateTransitionException("The PDF of invoice {$invoice->invoice_number} is not available.");
        }

        return Storage::disk('local')->download(
            $invoice->pdf_path,
            "{$invoice->invoice_number}.pdf",
            ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store'],
        );
    }
}
