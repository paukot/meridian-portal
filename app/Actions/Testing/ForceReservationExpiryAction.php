<?php

declare(strict_types=1);

namespace App\Actions\Testing;

use App\Actions\Inventory\ReleaseExpiredReservationsAction;
use App\Data\ExpiredHoldsData;
use App\Enums\ReservationStatus;
use App\Models\Order;
use App\Models\StockReservation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ForceReservationExpiryAction
{
    public function __construct(private readonly ReleaseExpiredReservationsAction $releaseExpired) {}

    /**
     * Expire matching stock holds now instead of after 30 minutes. A product filter backdates every
     * hold of the orders it finds, because the holds of one order always end together.
     *
     * One transaction, so the scheduler cannot expire the backdated holds first and make the
     * returned counts wrong.
     */
    public function execute(?int $orderId = null, ?int $productId = null): ExpiredHoldsData
    {
        return DB::transaction(function () use ($orderId, $productId): ExpiredHoldsData {
            $orderIds = StockReservation::query()
                ->where('status', ReservationStatus::Active)
                ->when($orderId, fn (Builder $query, int $orderId) => $query->where('order_id', $orderId))
                ->when($productId, fn (Builder $query, int $productId) => $query->where('product_id', $productId))
                ->distinct()
                ->pluck('order_id');

            Order::query()->whereKey($orderIds)->orderBy('id')->lockForUpdate()->get(['id']);
            StockReservation::query()
                ->whereIn('order_id', $orderIds)
                ->where('status', ReservationStatus::Active)
                ->update(['expires_at' => now()->subMinute()]);

            return $this->releaseExpired->execute($orderId, $productId);
        });
    }
}
