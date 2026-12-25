<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Data\ExpiredHoldsData;
use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Models\Order;
use App\Models\StockReservation;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ReleaseExpiredReservationsAction
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Expire unconfirmed orders whose stock hold ran out. Each order gets its own short
     * transaction, so a failure keeps the orders already done.
     *
     * @param  int|null  $orderId  Only look at this order.
     * @param  int|null  $productId  Only look at orders holding this product.
     */
    public function execute(?int $orderId = null, ?int $productId = null): ExpiredHoldsData
    {
        $orderIds = $this->expiredHolds()
            ->when($orderId, fn (Builder $query, int $orderId) => $query->where('order_id', $orderId))
            ->when($productId, fn (Builder $query, int $productId) => $query->where('product_id', $productId))
            ->distinct()
            ->orderBy('order_id')
            ->pluck('order_id');

        $reservations = 0;
        $orders = 0;

        foreach ($orderIds as $expiredOrderId) {
            $released = $this->expire($expiredOrderId);
            $reservations += $released;
            $orders += $released > 0 ? 1 : 0;
        }

        return new ExpiredHoldsData($reservations, $orders);
    }

    /**
     * Checks again under the order lock, because the vendor may have confirmed in the meantime.
     *
     * @return int How many reservations were released.
     */
    private function expire(int $orderId): int
    {
        return DB::transaction(function () use ($orderId): int {
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);

            if ($order->status !== OrderStatus::PendingConfirmation) {
                return 0;
            }

            $released = $this->expiredHolds()->where('order_id', $orderId)->update(['status' => ReservationStatus::Expired]);

            if ($released === 0) {
                return 0;
            }

            $order->status->assertTransitionTo(OrderStatus::Expired);
            $order->update(['status' => OrderStatus::Expired, 'expired_at' => now()]);
            $this->auditLogger->record(
                'order.reservation_expired',
                $order,
                oldValues: ['status' => OrderStatus::PendingConfirmation->value],
                newValues: ['status' => OrderStatus::Expired->value],
            );

            return $released;
        });
    }

    /**
     * @return Builder<StockReservation>
     */
    private function expiredHolds(): Builder
    {
        return StockReservation::query()
            ->where('status', ReservationStatus::Active)
            ->where('expires_at', '<=', now());
    }
}
