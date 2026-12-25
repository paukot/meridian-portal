<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\ResolvedPriceData;
use App\Models\Company;
use App\Models\Product;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a company can put on a quote or an order.
 */
class BuyerCatalog
{
    public function __construct(private readonly PricingResolver $pricingResolver) {}

    /**
     * @return Collection<int, Vendor>
     */
    public function vendors(Company $company): Collection
    {
        return Vendor::query()
            ->where('is_active', true)
            ->where('currency', $company->currency)
            ->orderBy('name')
            ->get();
    }

    /**
     * The products of one vendor, with the company's own price at every quantity.
     *
     * @return list<array<string, mixed>>
     */
    public function products(Company $company, Vendor $vendor): array
    {
        $products = Product::query()
            ->select('products.*')
            ->withHeldQuantity()
            ->inCatalogOf($company)
            ->forVendor($vendor->id)
            ->orderBy('sku')
            ->get()
            ->toBase();
        $priceBreaks = $this->pricingResolver->priceBreaks($company, $products);

        $options = $products->map(fn (Product $product): array => [
            ...$product->only(['id', 'sku', 'name']),
            'available' => max(0, $product->stock_on_hand - ($product->held_quantity ?? 0)),
            'prices' => array_map(
                fn (int $minQuantity, ResolvedPriceData $price): array => $price->toPriceBreak($minQuantity),
                array_keys($priceBreaks[$product->id]),
                $priceBreaks[$product->id],
            ),
        ]);

        return array_values($options->all());
    }
}
