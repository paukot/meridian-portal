<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToVendor;
use Carbon\CarbonInterface;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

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
 * @property int|null $held_quantity Only present after withHeldQuantity().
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
     * Units promised to open orders. Read fresh, so call it under a row lock before relying on it.
     */
    public function heldQuantity(): int
    {
        return (int) $this->stockReservations()->holdingStock()->sum(DB::raw('quantity - consumed_quantity'));
    }

    /**
     * Load `held_quantity` in the same query, for lists.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function withHeldQuantity(Builder $query): void
    {
        $query->addSelect(['held_quantity' => $this->heldQuantityQuery()]);
    }

    /**
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function inStock(Builder $query): void
    {
        $query->where($this->qualifyColumn('stock_on_hand'), '>', $this->heldQuantityQuery());
    }

    /**
     * At most this many units are left for new orders.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function lowOnStock(Builder $query, int $threshold): void
    {
        $query->where($this->qualifyColumn('stock_on_hand'), '<=', $this->heldQuantityQuery(plus: $threshold));
    }

    /**
     * Products a buyer company can order. ProductPolicy::view applies the same rule to one product.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function inCatalogOf(Builder $query, Company $company): void
    {
        $query->where($this->qualifyColumn('is_active'), true)
            ->whereHas('vendor', fn (Builder $vendors) => $vendors
                ->where('is_active', true)
                ->where('currency', $company->currency));
    }

    /**
     * Lock products before changing or promising their stock. Every caller locks in ID order, so
     * two orders for the same products cannot deadlock.
     *
     * Not lockForUpdate(): inserting quote and order lines makes PostgreSQL take a key-share lock
     * on each product in cart order, and FOR UPDATE conflicts with those.
     *
     * @param  Builder<static>  $query
     * @param  list<int>  $productIds
     */
    #[Scope]
    protected function lockedForStock(Builder $query, array $productIds): void
    {
        $query->whereKey($productIds)->orderBy('id')->lock('for no key update');
    }

    /**
     * Match part of the SKU or name, ignoring case.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $pattern = '%'.addcslashes($term, '%_\\').'%';

        $query->where(fn (Builder $query) => $query
            ->whereLike($this->qualifyColumn('sku'), $pattern)
            ->orWhereLike($this->qualifyColumn('name'), $pattern));
    }

    /**
     * @return Builder<StockReservation>
     */
    private function heldQuantityQuery(int $plus = 0): Builder
    {
        return StockReservation::query()
            ->selectRaw('coalesce(sum(quantity - consumed_quantity), 0) + ?', [$plus])
            ->whereColumn('stock_reservations.product_id', 'products.id')
            ->holdingStock();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_price_cents' => 'integer',
            'stock_on_hand' => 'integer',
            'held_quantity' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
