<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Actions\Catalog\DeletePriceListAction;
use App\Actions\Catalog\UpsertPriceListAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\SavePriceListRequest;
use App\Models\Company;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PriceListController extends Controller
{
    public function index(#[CurrentUser] User $user): Response
    {
        Gate::authorize('viewAny', PriceList::class);

        return Inertia::render('Vendor/PriceLists/Index', [
            'priceLists' => PriceList::query()
                ->with('company')
                ->withCount('items')
                ->forVendor((int) $user->vendor_id)
                ->orderByDesc('valid_from')
                ->orderByDesc('id')
                ->paginate(25)
                ->through(fn (PriceList $priceList): array => [
                    ...$priceList->only(['id', 'name', 'items_count']),
                    ...$this->validity($priceList),
                    'company' => $priceList->company->only(['id', 'name']),
                    'state' => $this->state($priceList),
                ]),
        ]);
    }

    public function create(#[CurrentUser] User $user): Response
    {
        Gate::authorize('create', PriceList::class);

        $vendor = $this->vendor($user);

        return Inertia::render('Vendor/PriceLists/Form', [
            'priceList' => null,
            'companies' => Company::query()
                ->where('is_active', true)
                ->where('currency', $vendor->currency)
                ->orderBy('name')
                ->get(['id', 'name']),
            'products' => $this->productOptions($vendor->id),
            'currency' => $vendor->currency,
        ]);
    }

    public function store(SavePriceListRequest $request, #[CurrentUser] User $user, UpsertPriceListAction $action): RedirectResponse
    {
        $action->create($user, $this->vendor($user), $request->company(), $request->toData());

        return redirect()->route('vendor.price-lists.index')->with('success', 'Price list created.');
    }

    public function edit(PriceList $priceList): Response
    {
        Gate::authorize('update', $priceList);

        return Inertia::render('Vendor/PriceLists/Form', [
            'priceList' => [
                ...$priceList->only(['id', 'name', 'company_id', 'is_active']),
                ...$this->validity($priceList),
                'items' => $priceList->items()->orderBy('id')->get()
                    ->map(fn (PriceListItem $item): array => $item->only(['product_id', 'unit_price_cents'])),
            ],
            'companies' => [$priceList->company->only(['id', 'name'])],
            'products' => $this->productOptions($priceList->vendor_id),
            'currency' => $priceList->vendor->currency,
        ]);
    }

    public function update(SavePriceListRequest $request, PriceList $priceList, #[CurrentUser] User $user, UpsertPriceListAction $action): RedirectResponse
    {
        $action->update($user, $priceList, $request->toData());

        return redirect()->route('vendor.price-lists.index')->with('success', 'Price list saved.');
    }

    public function destroy(PriceList $priceList, #[CurrentUser] User $user, DeletePriceListAction $action): RedirectResponse
    {
        Gate::authorize('delete', $priceList);

        $action->execute($user, $priceList);

        return redirect()->route('vendor.price-lists.index', status: 303)->with('success', 'Price list deleted.');
    }

    /**
     * @return array{valid_from: string, valid_until: string|null}
     */
    private function validity(PriceList $priceList): array
    {
        return [
            'valid_from' => $priceList->valid_from->format('Y-m-d'),
            'valid_until' => $priceList->valid_until?->format('Y-m-d'),
        ];
    }

    private function state(PriceList $priceList): string
    {
        return match (true) {
            ! $priceList->is_active => 'inactive',
            $priceList->valid_from->isFuture() => 'upcoming',
            $priceList->valid_until?->isPast() === true => 'ended',
            default => 'active',
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function productOptions(int $vendorId): array
    {
        $products = Product::query()->forVendor($vendorId)->orderBy('sku')->get()
            ->map(fn (Product $product): array => $product->only(['id', 'sku', 'name', 'base_price_cents', 'is_active']));

        return array_values($products->all());
    }

    private function vendor(User $user): Vendor
    {
        return Vendor::query()->findOrFail($user->vendor_id);
    }
}
