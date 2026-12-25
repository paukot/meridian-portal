<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Data\StockShortageData;
use App\Enums\PricingSource;
use App\Enums\ReservationStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockReservation;
use Carbon\CarbonImmutable;

class ReserveStockAction
{
    /**
     * Add the lines to a new order and reserve their stock. Call it inside the transaction that
     * creates the order, so a shortage leaves nothing behind.
     *
     * The products are locked before the lines are inserted, and checked with a clock read after
     * the lock, so waiting for another order cannot make an expired hold look valid.
     *
     * @param  list<array{product_id: int, sku_snapshot: string, name_snapshot: string, quantity: int, unit_price_cents: int, pricing_source: PricingSource, applied_rule_id: int|null, line_total_cents: int}>  $lines
     * @param  ReservationStatus  $status  Active for a hold that expires, Committed for one that does not.
     *
     * @throws InsufficientStockException naming every product that is short.
     */
    public function execute(Order $order, array $lines, ReservationStatus $status): void
    {
        $quantities = array_column($lines, 'quantity', 'product_id');
        $products = Product::query()->lockedForStock(array_keys($quantities))->get()->keyBy('id');
        $held = StockReservation::query()
            ->whereIn('product_id', array_keys($quantities))
            ->holdingStock()
            ->groupBy('product_id')
            ->selectRaw('product_id, sum(quantity - consumed_quantity) as held_quantity')
            ->pluck('held_quantity', 'product_id');

        $shortages = [];

        foreach ($quantities as $productId => $quantity) {
            $product = $products->findOrFail($productId);
            $available = max(0, $product->stock_on_hand - (int) $held->get($productId, 0));

            if ($quantity > $available) {
                $shortages[] = new StockShortageData($productId, $product->sku, $quantity, $available);
            }
        }

        if ($shortages !== []) {
            throw new InsufficientStockException($shortages);
        }

        $expiresAt = $status === ReservationStatus::Active
            ? CarbonImmutable::now()->addMinutes(config()->integer('meridian.reservation_minutes'))
            : null;

        foreach ($lines as $line) {
            $order->items()->create($line)->stockReservation()->create([
                'order_id' => $order->id,
                'product_id' => $line['product_id'],
                'quantity' => $line['quantity'],
                'status' => $status,
                'expires_at' => $expiresAt,
            ]);
        }
    }
}
