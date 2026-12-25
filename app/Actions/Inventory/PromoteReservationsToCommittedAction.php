<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Enums\ReservationStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Order;
use App\Models\Product;

class PromoteReservationsToCommittedAction
{
    /**
     * Turn the temporary holds of an order into allocations that never expire. Call it inside a
     * transaction that has locked the order.
     *
     * The product lock keeps another order from treating a hold as expired while it is promoted
     * here, which would sell the same units twice. The clock is read after the lock is granted.
     *
     * @throws InvalidStateTransitionException when a hold ran out. The scheduler expires the order.
     */
    public function execute(Order $order): void
    {
        $holds = $order->stockReservations()->where('status', ReservationStatus::Active);
        $productIds = array_values((clone $holds)->pluck('product_id')->map(fn (int $id): int => $id)->all());

        Product::query()->lockedForStock($productIds)->get(['id']);

        if ((clone $holds)->where('expires_at', '<=', now())->exists()) {
            throw new InvalidStateTransitionException('The stock hold of this order has expired.');
        }

        $holds->update(['status' => ReservationStatus::Committed, 'expires_at' => null]);
    }
}
