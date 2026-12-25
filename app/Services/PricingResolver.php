<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\ResolvedPriceData;
use App\Enums\PricingSource;
use App\Exceptions\ProductUnavailableException;
use App\Models\Company;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\VolumeTier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * The only place that decides a unit price (ADR-002): the company's contract price, else the
 * highest volume tier the quantity reaches, else the base price. Rules never stack.
 */
class PricingResolver
{
    /**
     * @throws ProductUnavailableException
     */
    public function resolve(
        Company $company,
        Product $product,
        int $quantity,
        ?CarbonImmutable $asOf = null,
    ): ResolvedPriceData {
        return $this->resolveMany($company, collect([$product]), [$product->id => $quantity], $asOf)[$product->id];
    }

    /**
     * Prices any number of products with two queries.
     *
     * @param  Collection<int, Product>  $products
     * @param  array<int, int>  $quantitiesByProductId
     * @return array<int, ResolvedPriceData> Keyed by product ID.
     *
     * @throws ProductUnavailableException
     */
    public function resolveMany(
        Company $company,
        Collection $products,
        array $quantitiesByProductId,
        ?CarbonImmutable $asOf = null,
    ): array {
        foreach ($products as $product) {
            if (($quantitiesByProductId[$product->id] ?? 0) < 1) {
                throw new InvalidArgumentException("Product {$product->id} needs a quantity of at least 1.");
            }
        }

        $contractItems = $this->contractItems($company, $products, $asOf);
        $tiers = $this->tiers($products);
        $prices = [];

        foreach ($products as $product) {
            $prices[$product->id] = $this->price(
                $product,
                $quantitiesByProductId[$product->id],
                $contractItems->get($product->id),
                $tiers->get($product->id, collect()),
            );
        }

        return $prices;
    }

    /**
     * The price at quantity 1 and at every quantity where it changes, so a page can show the right
     * price for any quantity without doing price math. Uses two queries.
     *
     * @param  Collection<int, Product>  $products
     * @return array<int, non-empty-array<int, ResolvedPriceData>> Prices keyed by product ID, then by minimum quantity.
     *
     * @throws ProductUnavailableException
     */
    public function priceBreaks(Company $company, Collection $products, ?CarbonImmutable $asOf = null): array
    {
        $contractItems = $this->contractItems($company, $products, $asOf);
        $tiers = $this->tiers($products);
        $breaks = [];

        foreach ($products as $product) {
            $contractItem = $contractItems->get($product->id);
            $productTiers = $tiers->get($product->id, collect());
            $breaks[$product->id] = [1 => $this->price($product, 1, $contractItem, $productTiers)];

            if ($contractItem !== null) {
                continue;
            }

            foreach ($productTiers->sortBy('min_quantity') as $tier) {
                $breaks[$product->id][$tier->min_quantity] = $this->price($product, $tier->min_quantity, null, $productTiers);
            }
        }

        return $breaks;
    }

    /**
     * @param  Collection<int, VolumeTier>  $tiers
     */
    private function price(Product $product, int $quantity, ?PriceListItem $contractItem, Collection $tiers): ResolvedPriceData
    {
        if (! $product->is_active) {
            throw new ProductUnavailableException($product->sku);
        }

        if ($contractItem !== null) {
            return new ResolvedPriceData(
                $contractItem->unit_price_cents,
                PricingSource::PriceList,
                $contractItem->price_list_id,
                $product->currency,
            );
        }

        $tier = $tiers->where('min_quantity', '<=', $quantity)->sortByDesc('min_quantity')->first();

        if ($tier !== null) {
            $discountCents = intdiv(($product->base_price_cents * $tier->discount_bps) + 5_000, 10_000);

            return new ResolvedPriceData(
                max(1, $product->base_price_cents - $discountCents),
                PricingSource::VolumeTier,
                $tier->id,
                $product->currency,
            );
        }

        return new ResolvedPriceData($product->base_price_cents, PricingSource::Base, null, $product->currency);
    }

    /**
     * The contract price that applies to each product. When lists overlap, the one that started
     * last wins, then the newest.
     *
     * @param  Collection<int, Product>  $products
     * @return Collection<int, PriceListItem> Keyed by product ID.
     */
    private function contractItems(Company $company, Collection $products, ?CarbonImmutable $asOf): Collection
    {
        $asOf = ($asOf ?? CarbonImmutable::now())->utc();

        return PriceListItem::query()
            ->select('price_list_items.*')
            ->join('price_lists', 'price_lists.id', '=', 'price_list_items.price_list_id')
            ->join('products', 'products.id', '=', 'price_list_items.product_id')
            ->whereColumn('price_lists.vendor_id', 'products.vendor_id')
            ->whereIn('price_list_items.product_id', $products->pluck('id'))
            ->where('price_lists.company_id', $company->id)
            ->where('price_lists.is_active', true)
            ->where('price_lists.valid_from', '<=', $asOf)
            ->where(fn (Builder $query) => $query
                ->whereNull('price_lists.valid_until')
                ->orWhere('price_lists.valid_until', '>=', $asOf))
            ->orderByDesc('price_lists.valid_from')
            ->orderByDesc('price_lists.id')
            ->get()
            ->toBase()
            ->unique('product_id')
            ->keyBy('product_id');
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Collection<int, VolumeTier>> Keyed by product ID.
     */
    private function tiers(Collection $products): Collection
    {
        return VolumeTier::query()
            ->whereIn('product_id', $products->pluck('id'))
            ->get()
            ->toBase()
            ->groupBy('product_id');
    }
}
