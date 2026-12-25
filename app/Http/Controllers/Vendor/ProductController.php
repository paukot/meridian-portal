<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Actions\Catalog\UpsertProductAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\SaveProductRequest;
use App\Models\Product;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VolumeTier;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request, #[CurrentUser] User $user): Response
    {
        Gate::authorize('viewAny', Product::class);

        $search = $request->string('search')->trim()->limit(200, '')->toString();

        return Inertia::render('Vendor/Products/Index', [
            'products' => Product::query()
                ->select('products.*')
                ->withHeldQuantity()
                ->forVendor((int) $user->vendor_id)
                ->when($search !== '', fn (Builder $query) => $query->search($search))
                ->orderBy('sku')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (Product $product): array => [
                    ...$product->only(['id', 'sku', 'name', 'base_price_cents', 'currency', 'stock_on_hand', 'is_active']),
                    'held_quantity' => $product->held_quantity ?? 0,
                ]),
            'filters' => ['search' => $search],
        ]);
    }

    public function create(#[CurrentUser] User $user): Response
    {
        Gate::authorize('create', Product::class);

        return Inertia::render('Vendor/Products/Form', ['product' => null, 'tiers' => [], 'currency' => $this->vendor($user)->currency]);
    }

    public function store(SaveProductRequest $request, #[CurrentUser] User $user, UpsertProductAction $action): RedirectResponse
    {
        $product = $action->execute($user, $this->vendor($user), $request->toData(), openingStock: $request->integer('stock_on_hand'));

        return redirect()->route('vendor.products.edit', $product)
            ->with('success', "Product {$product->sku} created. You can add volume discounts below.");
    }

    public function edit(Product $product): Response
    {
        Gate::authorize('update', $product);

        return Inertia::render('Vendor/Products/Form', [
            'product' => $product->only(['id', 'sku', 'name', 'description', 'base_price_cents', 'is_active']),
            'tiers' => $product->volumeTiers()->orderBy('min_quantity')->get()
                ->map(fn (VolumeTier $tier): array => $tier->only(['min_quantity', 'discount_bps'])),
            'currency' => $product->currency,
        ]);
    }

    public function update(SaveProductRequest $request, Product $product, #[CurrentUser] User $user, UpsertProductAction $action): RedirectResponse
    {
        $action->execute($user, $this->vendor($user), $request->toData(), $product);

        return back(303)->with('success', 'Product saved.');
    }

    private function vendor(User $user): Vendor
    {
        return Vendor::query()->findOrFail($user->vendor_id);
    }
}
