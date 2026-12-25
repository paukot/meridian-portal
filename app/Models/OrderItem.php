<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PricingSource;
use Carbon\CarbonInterface;
use Database\Factories\OrderItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $order_id
 * @property int $product_id
 * @property string $sku_snapshot
 * @property string $name_snapshot
 * @property int $quantity
 * @property int $fulfilled_quantity
 * @property int $unit_price_cents
 * @property PricingSource $pricing_source
 * @property int|null $applied_rule_id
 * @property int $line_total_cents
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Order $order
 * @property-read Product $product
 * @property-read StockReservation|null $stockReservation
 * @property-read Collection<int, ShipmentItem> $shipmentItems
 */
#[Fillable([
    'order_id',
    'product_id',
    'sku_snapshot',
    'name_snapshot',
    'quantity',
    'fulfilled_quantity',
    'unit_price_cents',
    'pricing_source',
    'applied_rule_id',
    'line_total_cents',
])]
class OrderItem extends Model
{
    /** @use HasFactory<OrderItemFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return HasOne<StockReservation, $this>
     */
    public function stockReservation(): HasOne
    {
        return $this->hasOne(StockReservation::class);
    }

    /**
     * @return HasMany<ShipmentItem, $this>
     */
    public function shipmentItems(): HasMany
    {
        return $this->hasMany(ShipmentItem::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'fulfilled_quantity' => 'integer',
            'unit_price_cents' => 'integer',
            'pricing_source' => PricingSource::class,
            'line_total_cents' => 'integer',
        ];
    }
}
