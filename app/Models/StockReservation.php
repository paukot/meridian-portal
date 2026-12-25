<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReservationStatus;
use Carbon\CarbonInterface;
use Database\Factories\StockReservationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Units an open order claims. Active holds expire; committed allocations do not (ADR-003).
 *
 * @property int $id
 * @property int $product_id
 * @property int $order_id
 * @property int $order_item_id
 * @property int $quantity
 * @property int $consumed_quantity
 * @property ReservationStatus $status
 * @property CarbonInterface|null $expires_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Product $product
 * @property-read Order $order
 * @property-read OrderItem $orderItem
 */
#[Fillable([
    'product_id',
    'order_id',
    'order_item_id',
    'quantity',
    'consumed_quantity',
    'status',
    'expires_at',
])]
class StockReservation extends Model
{
    /** @use HasFactory<StockReservationFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<OrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * Only reservations that still take units away from what others can buy: committed ones, and
     * active holds that have not run out. A hold stops counting the moment it expires, even
     * before the scheduler marks it as expired.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function holdingStock(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where($this->qualifyColumn('status'), ReservationStatus::Committed)
            ->orWhere(fn (Builder $query) => $query
                ->where($this->qualifyColumn('status'), ReservationStatus::Active)
                ->where($this->qualifyColumn('expires_at'), '>', now())));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'consumed_quantity' => 'integer',
            'status' => ReservationStatus::class,
            'expires_at' => 'datetime',
        ];
    }
}
