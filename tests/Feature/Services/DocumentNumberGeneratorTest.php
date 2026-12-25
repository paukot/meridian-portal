<?php

declare(strict_types=1);

use App\Contracts\DocumentNumberGenerator;
use Illuminate\Support\Facades\DB;

it('formats numbers with prefix, year and six digits', function (string $method, string $prefix): void {
    $this->travelTo('2026-06-15 12:00:00');

    expect(app(DocumentNumberGenerator::class)->{$method}())->toMatch("/^{$prefix}-2026-\d{6}$/");
})->with([
    ['nextQuoteNumber', 'QT'],
    ['nextOrderNumber', 'ORD'],
    ['nextShipmentNumber', 'SHP'],
    ['nextInvoiceNumber', 'INV'],
]);

it('counts each document type separately', function (): void {
    DB::statement('ALTER SEQUENCE seq_quote_number RESTART WITH 41');
    DB::statement('ALTER SEQUENCE seq_order_number RESTART WITH 7');
    $generator = app(DocumentNumberGenerator::class);

    expect($generator->nextQuoteNumber())->toEndWith('-000041')
        ->and($generator->nextOrderNumber())->toEndWith('-000007')
        ->and($generator->nextQuoteNumber())->toEndWith('-000042');
});

it('never reuses a number from a rolled-back transaction', function (): void {
    $generator = app(DocumentNumberGenerator::class);

    DB::beginTransaction();
    $lost = $generator->nextInvoiceNumber();
    DB::rollBack();

    expect((int) substr($generator->nextInvoiceNumber(), -6))->toBe((int) substr($lost, -6) + 1);
});
