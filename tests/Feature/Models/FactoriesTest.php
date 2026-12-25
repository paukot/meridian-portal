<?php

declare(strict_types=1);

use App\Models\BulkImport;
use App\Models\BulkImportRow;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PriceListItem;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\ShipmentItem;
use App\Models\StockReservation;

/*
 * Tenant tests are only worth something if the factories never mix tenants by accident.
 */
it('keeps a reservation, its order line and product in one tenant', function (): void {
    $reservation = StockReservation::factory()->create();

    expect($reservation->order_id)->toBe($reservation->orderItem->order_id)
        ->and($reservation->product_id)->toBe($reservation->orderItem->product_id)
        ->and($reservation->product->vendor_id)->toBe($reservation->order->vendor_id)
        ->and($reservation->order->placedBy->company_id)->toBe($reservation->order->company_id);
});

it('keeps a shipment line on the order being shipped', function (): void {
    $line = ShipmentItem::factory()->create();

    expect($line->orderItem->order_id)->toBe($line->shipment->order_id)
        ->and($line->shipment->vendor_id)->toBe($line->shipment->order->vendor_id)
        ->and($line->shipment->shippedBy->vendor_id)->toBe($line->shipment->vendor_id);
});

it('copies tenants and totals from the order to its invoice', function (): void {
    $order = Order::factory()->confirmed()->create(['total_cents' => 99_900]);
    $invoice = Invoice::factory()->for($order)->create();

    expect($invoice->only(['company_id', 'vendor_id', 'total_cents']))
        ->toBe($order->only(['company_id', 'vendor_id', 'total_cents']))
        ->and($order->confirmedBy?->vendor_id)->toBe($order->vendor_id);
});

it('takes products from the vendor of the parent record', function (): void {
    $quoteItem = QuoteItem::factory()->create();
    $priceListItem = PriceListItem::factory()->create();
    $importRow = BulkImportRow::factory()->create();

    expect($quoteItem->product->vendor_id)->toBe($quoteItem->quote->vendor_id)
        ->and($quoteItem->sku_snapshot)->toBe($quoteItem->product->sku)
        ->and($priceListItem->product->vendor_id)->toBe($priceListItem->priceList->vendor_id)
        ->and($importRow->resolvedProduct?->vendor_id)->toBe($importRow->bulkImport->vendor_id);
});

it('can create every state', function (string $model, array $states): void {
    foreach ($states as $state) {
        $model::factory()->{$state}()->create();
    }

    expect($model::query()->distinct()->count('status'))->toBe(count($states));
})->with([
    'quotes' => [Quote::class, ['submitted', 'approved', 'rejected', 'converted', 'expired']],
    'orders' => [Order::class, ['confirmed', 'partiallyFulfilled', 'fulfilled', 'cancelled', 'expired']],
    'reservations' => [StockReservation::class, ['committed', 'consumed', 'released', 'expired']],
    'invoices' => [Invoice::class, ['issued', 'overdue', 'paid', 'void']],
    'bulk imports' => [BulkImport::class, ['processing', 'completed', 'completedWithWarnings', 'failed']],
    'bulk import rows' => [BulkImportRow::class, ['invalid']],
]);
