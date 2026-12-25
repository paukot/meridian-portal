<?php

declare(strict_types=1);

use App\Models\BulkImport;
use App\Models\BulkImportRow;
use App\Models\Company;
use App\Models\IdempotencyKey;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\ShipmentItem;
use App\Models\StockReservation;
use App\Models\Vendor;
use App\Models\VolumeTier;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;

it('rejects values outside a CHECK constraint', function (string $model, array $attributes, string $constraint): void {
    expect(fn () => $model::factory()->create($attributes))->toThrow(QueryException::class, $constraint);
})->with([
    'free product' => [Product::class, ['base_price_cents' => 0], 'products_base_price_cents_check'],
    'negative stock' => [Product::class, ['stock_on_hand' => -1], 'products_stock_on_hand_check'],
    'price list ending before it starts' => [PriceList::class, ['valid_from' => '2026-02-01', 'valid_until' => '2026-01-01'], 'price_lists_validity_check'],
    'free contract price' => [PriceListItem::class, ['unit_price_cents' => 0], 'price_list_items_unit_price_cents_check'],
    'tier for a single unit' => [VolumeTier::class, ['min_quantity' => 1], 'volume_tiers_min_quantity_check'],
    'tier without discount' => [VolumeTier::class, ['discount_bps' => 0], 'volume_tiers_discount_bps_check'],
    'tier with full discount' => [VolumeTier::class, ['discount_bps' => 10_000], 'volume_tiers_discount_bps_check'],
    'quote tax rate over 100%' => [Quote::class, ['tax_rate_bps' => 10_001], 'quotes_tax_rate_bps_check'],
    'negative quote subtotal' => [Quote::class, ['subtotal_cents' => -1], 'quotes_subtotal_cents_check'],
    'negative quote tax' => [Quote::class, ['tax_cents' => -1], 'quotes_tax_cents_check'],
    'negative quote total' => [Quote::class, ['total_cents' => -1], 'quotes_total_cents_check'],
    'quote line without units' => [QuoteItem::class, ['quantity' => 0, 'line_total_cents' => 1], 'quote_items_quantity_check'],
    'free quote line' => [QuoteItem::class, ['unit_price_cents' => 0, 'line_total_cents' => 1], 'quote_items_unit_price_cents_check'],
    'quote line totalling zero' => [QuoteItem::class, ['line_total_cents' => 0], 'quote_items_line_total_cents_check'],
    'order tax rate over 100%' => [Order::class, ['tax_rate_bps' => 10_001], 'orders_tax_rate_bps_check'],
    'negative order subtotal' => [Order::class, ['subtotal_cents' => -1], 'orders_subtotal_cents_check'],
    'negative order tax' => [Order::class, ['tax_cents' => -1], 'orders_tax_cents_check'],
    'negative order total' => [Order::class, ['total_cents' => -1], 'orders_total_cents_check'],
    'order line without units' => [OrderItem::class, ['quantity' => 0, 'line_total_cents' => 1], 'order_items_quantity_check'],
    'free order line' => [OrderItem::class, ['unit_price_cents' => 0, 'line_total_cents' => 1], 'order_items_unit_price_cents_check'],
    'order line totalling zero' => [OrderItem::class, ['line_total_cents' => 0], 'order_items_line_total_cents_check'],
    'more shipped than ordered' => [OrderItem::class, ['quantity' => 2, 'fulfilled_quantity' => 3], 'order_items_fulfilled_quantity_check'],
    'reservation without units' => [StockReservation::class, ['quantity' => 0], 'stock_reservations_quantity_check'],
    'more consumed than reserved' => [StockReservation::class, ['quantity' => 2, 'consumed_quantity' => 3], 'stock_reservations_consumed_check'],
    'active hold that never expires' => [StockReservation::class, ['expires_at' => null], 'stock_reservations_active_expiry_check'],
    'shipment line without units' => [ShipmentItem::class, ['quantity' => 0], 'shipment_items_quantity_check'],
    'invoice tax rate over 100%' => [Invoice::class, ['tax_rate_bps' => 10_001], 'invoices_tax_rate_bps_check'],
    'negative invoice subtotal' => [Invoice::class, ['subtotal_cents' => -1], 'invoices_subtotal_cents_check'],
    'negative invoice tax' => [Invoice::class, ['tax_cents' => -1], 'invoices_tax_cents_check'],
    'negative invoice total' => [Invoice::class, ['total_cents' => -1], 'invoices_total_cents_check'],
]);

it('lets a committed allocation have no expiry', function (): void {
    expect(StockReservation::factory()->committed()->create()->expires_at)->toBeNull();
});

it('converts a quote into one order at most', function (): void {
    $quote = Quote::factory()->approved()->create();
    Order::factory()->fromQuote($quote)->create();

    expect(fn () => Order::factory()->fromQuote($quote)->create())
        ->toThrow(UniqueConstraintViolationException::class, 'orders_quote_id_unique');
});

it('accepts an order idempotency key once per company', function (): void {
    $company = Company::factory()->create();
    Order::factory()->for($company)->create(['idempotency_key' => 'checkout-1']);
    Order::factory()->create(['idempotency_key' => 'checkout-1']);

    expect(fn () => Order::factory()->for($company)->create(['idempotency_key' => 'checkout-1']))
        ->toThrow(UniqueConstraintViolationException::class, 'orders_company_idempotency_key_unique');
});

it('allows any number of orders without a quote or idempotency key', function (): void {
    Order::factory()->count(2)->for(Company::factory())->create();

    expect(Order::query()->count())->toBe(2);
});

it('links a quote to one bulk import at most', function (): void {
    $quote = Quote::factory()->create();
    BulkImport::factory()->count(2)->create();
    BulkImport::factory()->completed()->create(['resulting_quote_id' => $quote->id]);

    expect(fn () => BulkImport::factory()->completed()->create(['resulting_quote_id' => $quote->id]))
        ->toThrow(UniqueConstraintViolationException::class, 'bulk_imports_resulting_quote_id_unique');
});

it('rejects a duplicate', function (Closure $create): void {
    expect($create)->toThrow(UniqueConstraintViolationException::class);
})->with([
    'SKU within a vendor' => fn () => Product::factory()->count(2)->for(Vendor::factory())->create(['sku' => 'VALVE-200']),
    'invoice for an order' => fn () => Invoice::factory()->count(2)->for(Order::factory())->create(),
    'row number within an import' => fn () => BulkImportRow::factory()->count(2)->for(BulkImport::factory())->create(['row_number' => 2]),
    'stored response for a company and key' => fn () => IdempotencyKey::factory()->count(2)->for(Company::factory())->create(['key' => 'checkout-1']),
]);
