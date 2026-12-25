<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\DocumentNumberGenerator;
use Illuminate\Support\Facades\DB;

class SequenceDocumentNumberGenerator implements DocumentNumberGenerator
{
    public function nextQuoteNumber(): string
    {
        return $this->next('QT', 'seq_quote_number');
    }

    public function nextOrderNumber(): string
    {
        return $this->next('ORD', 'seq_order_number');
    }

    public function nextShipmentNumber(): string
    {
        return $this->next('SHP', 'seq_shipment_number');
    }

    public function nextInvoiceNumber(): string
    {
        return $this->next('INV', 'seq_invoice_number');
    }

    /**
     * The counter does not restart each year; the year only shows when the number was allocated.
     */
    private function next(string $prefix, string $sequence): string
    {
        $value = DB::scalar('SELECT nextval(?::regclass)', [$sequence]);

        return sprintf('%s-%s-%06d', $prefix, now()->format('Y'), $value);
    }
}
