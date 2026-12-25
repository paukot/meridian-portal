<?php

declare(strict_types=1);

namespace App\Contracts;

/**
 * Allocates unique document numbers. Numbers may have gaps: one used in a rolled-back transaction
 * is never handed out again.
 */
interface DocumentNumberGenerator
{
    public function nextQuoteNumber(): string;

    public function nextOrderNumber(): string;

    public function nextShipmentNumber(): string;

    public function nextInvoiceNumber(): string;
}
