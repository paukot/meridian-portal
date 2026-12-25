<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Enums\ReservationStatus;
use App\Models\Order;

class ReleaseOrderReservationsAction
{
    /**
     * Give the units of a cancelled order back. Call it inside a transaction that has locked the
     * order. It only frees stock, so the products need no lock.
     */
    public function execute(Order $order): void
    {
        $order->stockReservations()
            ->whereIn('status', [ReservationStatus::Active, ReservationStatus::Committed])
            ->update(['status' => ReservationStatus::Released, 'expires_at' => null]);
    }
}
