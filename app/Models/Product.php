<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Carbon\CarbonInterface;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $vendor_id
 * @property string $sku
 * @property string $name
 * @property string|null $description
 * @property int $base_price_cents
 * @property string $currency
 * @property int $stock_on_hand
 * @property bool $is_active
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property-read Vendor $vendor
 * @property-read Collection<int, VolumeTier> $volumeTiers
 * @property-read Collection<int, PriceListItem> $priceListItems
 * @property-read Collection<int, StockReservation> $stockReservations
 */
#[Fillable([
    'vendor_id',
    'sku',
    'name',
    'description',
    'base_price_cents',
    'currency',
    'stock_on_hand',
    'is_active',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use BelongsToVendor, HasFactory;

    /**
     * @return HasMany<VolumeTier, $this>
     */
    public function volumeTiers(): HasMany
    {
        return $this->hasMany(VolumeTier::class);
    }

    /**
     * @return HasMany<PriceListItem, $this>
     */
    public function priceListItems(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    /**
     * @return HasMany<StockReservation, $this>
     */
    public function stockReservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_price_cents' => 'integer',
            'stock_on_hand' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
