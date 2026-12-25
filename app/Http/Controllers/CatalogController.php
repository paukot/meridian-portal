<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ResolvedPriceData;
use App\Http\Requests\Catalog\IndexCatalogRequest;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VolumeTier;
use App\Services\PricingResolver;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function __invoke(
        IndexCatalogRequest $request,
        #[CurrentUser] User $user,
        PricingResolver $pricingResolver,
    ): Response {
        $company = $user->company;
        $vendorId = $request->filled('vendor_id') ? $request->integer('vendor_id') : null;
        $search = $request->string('search')->trim()->toString();
        $isInStockOnly = $request->boolean('in_stock');

        $products = function () use ($company, $user, $vendorId, $search, $isInStockOnly, $pricingResolver): LengthAwarePaginator {
            $products = Product::query()
                ->with(['vendor', 'volumeTiers'])
                ->select('products.*')
                ->withHeldQuantity()
                ->when($company, fn (Builder $query, Company $company) => $query->inCatalogOf($company))
                ->when($user->vendor_id, fn (Builder $query, int $ownVendorId) => $query->forVendor($ownVendorId))
                ->when($vendorId, fn (Builder $query, int $vendorId) => $query->forVendor($vendorId))
                ->when($search !== '', fn (Builder $query) => $query->search($search))
                ->when($isInStockOnly, fn (Builder $query) => $query->inStock())
                ->orderBy('sku')
                ->orderBy('id')
                ->paginate(25)
                ->withQueryString();

            $priceBreaks = $company === null ? [] : $pricingResolver->priceBreaks($company, $products->getCollection()->toBase());

            return $products->through(fn (Product $product): array => $this->row($product, $priceBreaks[$product->id] ?? null));
        };

        return Inertia::render('Catalog/Index', [
            'products' => $products,
            'vendors' => fn (): ?array => $this->vendorOptions($user),
            'filters' => ['vendor_id' => $vendorId, 'search' => $search, 'in_stock' => $isInStockOnly],
        ]);
    }

    /**
     * Buyers get available units and their own prices. Only vendors and admins see stock on hand
     * and held units, which would tell buyers how much others have ordered.
     *
     * @param  array<int, ResolvedPriceData>|null  $priceBreaks
     * @return array<string, mixed>
     */
    private function row(Product $product, ?array $priceBreaks): array
    {
        $heldQuantity = $product->held_quantity ?? 0;

        return [
            ...$product->only(['id', 'sku', 'name', 'description', 'base_price_cents', 'currency', 'is_active']),
            'vendor' => $product->vendor->only(['id', 'name']),
            'available' => max(0, $product->stock_on_hand - $heldQuantity),
            'stock' => $priceBreaks === null
                ? ['on_hand' => $product->stock_on_hand, 'held' => $heldQuantity]
                : null,
            'tiers' => $product->volumeTiers->sortBy('min_quantity')->values()
                ->map(fn (VolumeTier $tier): array => $tier->only(['min_quantity', 'discount_bps'])),
            'prices' => $priceBreaks === null ? null : array_map(
                fn (int $minQuantity, ResolvedPriceData $price): array => $price->toPriceBreak($minQuantity),
                array_keys($priceBreaks),
                $priceBreaks,
            ),
        ];
    }

    /**
     * @return list<array{id: int, name: string}>|null Null for vendor managers, who only see their own products.
     */
    private function vendorOptions(User $user): ?array
    {
        if ($user->vendor_id !== null) {
            return null;
        }

        $vendors = Vendor::query()
            ->when($user->company, fn (Builder $query, Company $company) => $query
                ->where('is_active', true)
                ->where('currency', $company->currency))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Vendor $vendor): array => ['id' => $vendor->id, 'name' => $vendor->name]);

        return array_values($vendors->all());
    }
}
