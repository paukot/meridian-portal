<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\InvoicePdfRenderer;
use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Canvas;

/**
 * DomPDF keeps a whole document in memory, about 100 MB for 1,000 lines. Long invoices are therefore
 * drawn as several small documents on one canvas, each starting on a new page.
 */
class DompdfInvoiceRenderer implements InvoicePdfRenderer
{
    private const int LINES_PER_PART = 100;

    public function render(Invoice $invoice): string
    {
        $invoice->loadMissing(['company', 'vendor', 'order.items']);

        $parts = $invoice->order->items->sortBy('id')->chunk(self::LINES_PER_PART);
        $canvas = null;

        foreach ($parts as $index => $items) {
            $canvas = $this->draw($canvas, [
                'invoice' => $invoice,
                'items' => $items,
                'isFirst' => $index === 0,
                'isLast' => $index === $parts->count() - 1,
            ]);

            // The frames of a document reference each other, so PHP does not free them by itself.
            gc_collect_cycles();
        }

        return (string) $canvas?->output();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function draw(?Canvas $canvas, array $data): Canvas
    {
        $document = Pdf::loadView('pdf.invoice', $data)
            ->setPaper('a4')
            ->setOption(['isFontSubsettingEnabled' => true])
            ->getDomPDF();

        if ($canvas !== null) {
            $canvas->new_page();
            $document->setCanvas($canvas);
            $document->getFontMetrics()->setCanvas($canvas);
        }

        $document->render();

        return $document->getCanvas();
    }
}
