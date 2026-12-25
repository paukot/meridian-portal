<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Contracts\DocumentNumberGenerator;
use App\Data\ShipmentData;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateShipmentAction
{
    public function __construct(
        private readonly DocumentNumberGenerator $numbers,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Send some or all of the units still open. Stock on hand and the reservation drop by the same
     * number, so what others can buy does not change. The order lock covers its lines and
     * reservations, because every action that changes them takes it first.
     *
     * @throws InvalidStateTransitionException when the order is not confirmed or its invoice is void.
     * @throws ValidationException when a line is not part of the order or has fewer units left.
     */
    public function execute(User $actor, Order $order, ShipmentData $data): Shipment
    {
        return DB::transaction(function () use ($actor, $order, $data): Shipment {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (! in_array($order->status, [OrderStatus::Confirmed, OrderStatus::PartiallyFulfilled], true)) {
                throw new InvalidStateTransitionException('Only confirmed orders can be shipped.');
            }

            $invoice = Invoice::query()->where('order_id', $order->id)->lockForUpdate()->first();

            if ($invoice?->status === InvoiceStatus::Void) {
                throw new InvalidStateTransitionException('The invoice of this order is void, so its goods cannot be shipped.');
            }

            $items = $order->items()->with('stockReservation')->get()->toBase()->keyBy('id');
            $this->ensureUnitsAreOpen($items, $data->quantities);

            $shipment = Shipment::query()->create([
                'number' => $this->numbers->nextShipmentNumber(),
                'order_id' => $order->id,
                'vendor_id' => $order->vendor_id,
                'shipped_by' => $actor->id,
                'carrier' => $data->carrier,
                'tracking_number' => $data->trackingNumber,
                'notes' => $data->notes,
                'shipped_at' => now(),
            ]);
            $this->moveStock($shipment, $items, $data->quantities);

            $this->auditLogger->record('shipment.created', $shipment, $actor, null, [
                'number' => $shipment->number,
                'items' => array_values($items->only(array_keys($data->quantities))->map(fn (OrderItem $item): array => [
                    'sku' => $item->sku_snapshot,
                    'quantity' => $data->quantities[$item->id],
                ])->all()),
            ], ['order' => $order->number]);
            $this->updateOrderStatus($actor, $order, $shipment, $items);

            return $shipment;
        });
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @param  array<int, int>  $quantities
     *
     * @throws ValidationException
     */
    private function ensureUnitsAreOpen(Collection $items, array $quantities): void
    {
        foreach ($quantities as $itemId => $quantity) {
            $item = $items->get($itemId);

            if ($item === null) {
                throw ValidationException::withMessages(['items' => 'Choose lines of this order.']);
            }

            $open = $item->quantity - $item->fulfilled_quantity;

            if ($quantity > $open) {
                throw ValidationException::withMessages([
                    'items' => "{$item->sku_snapshot} has {$open} units left to ship.",
                ]);
            }
        }
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     * @param  array<int, int>  $quantities
     */
    private function moveStock(Shipment $shipment, Collection $items, array $quantities): void
    {
        $productIds = array_values($items->only(array_keys($quantities))->map(fn (OrderItem $item): int => $item->product_id)->all());
        $products = Product::query()->lockedForStock($productIds)->get()->keyBy('id');

        foreach ($quantities as $itemId => $quantity) {
            $item = $items->firstOrFail('id', $itemId);
            $reservation = StockReservation::query()->where('order_item_id', $itemId)->sole();
            $consumed = $reservation->consumed_quantity + $quantity;

            $shipment->items()->create(['order_item_id' => $itemId, 'quantity' => $quantity]);
            $item->update(['fulfilled_quantity' => $item->fulfilled_quantity + $quantity]);
            $products->findOrFail($item->product_id)->decrement('stock_on_hand', $quantity);
            $reservation->update([
                'consumed_quantity' => $consumed,
                'status' => $consumed === $reservation->quantity ? ReservationStatus::Consumed : $reservation->status,
            ]);
        }
    }

    /**
     * @param  Collection<int, OrderItem>  $items
     */
    private function updateOrderStatus(User $actor, Order $order, Shipment $shipment, Collection $items): void
    {
        $oldStatus = $order->status;
        $isComplete = $items->every(fn (OrderItem $item): bool => $item->fulfilled_quantity === $item->quantity);
        $newStatus = $isComplete ? OrderStatus::Fulfilled : OrderStatus::PartiallyFulfilled;

        if ($newStatus === $oldStatus) {
            return;
        }

        $oldStatus->assertTransitionTo($newStatus);
        $order->update(['status' => $newStatus, 'fulfilled_at' => $isComplete ? now() : null]);
        $this->auditLogger->record(
            'order.status_changed',
            $order,
            $actor,
            ['status' => $oldStatus->value],
            ['status' => $newStatus->value],
            ['shipment' => $shipment->number],
        );
    }
}
