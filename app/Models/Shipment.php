<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Carbon\CarbonInterface;
use Database\Factories\ShipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $number
 * @property int $order_id
 * @property int $vendor_id
 * @property int $shipped_by
 * @property string|null $carrier
 * @property string|null $tracking_number
 * @property string|null $notes
 * @property CarbonInterface $shipped_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Vendor $vendor
 * @property-read Order $order
 * @property-read Collection<int, ShipmentItem> $items
 * @property-read User $shippedBy
 */
#[Fillable([
    'number',
    'order_id',
    'vendor_id',
    'shipped_by',
    'carrier',
    'tracking_number',
    'notes',
    'shipped_at',
])]
class Shipment extends Model
{
    /** @use HasFactory<ShipmentFactory> */
    use BelongsToVendor, HasFactory;

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return HasMany<ShipmentItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ShipmentItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function shippedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'shipped_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'shipped_at' => 'datetime',
        ];
    }
}
