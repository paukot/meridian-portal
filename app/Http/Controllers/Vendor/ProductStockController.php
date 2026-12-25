<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Actions\Catalog\AdjustProductStockAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\AdjustStockRequest;
use App\Models\Product;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

class ProductStockController extends Controller
{
    public function __invoke(
        AdjustStockRequest $request,
        Product $product,
        #[CurrentUser] User $user,
        AdjustProductStockAction $action,
    ): RedirectResponse {
        $product = $action->execute($user, $product, $request->integer('stock_on_hand'), $request->string('reason')->toString());

        return back(303)->with('success', "Stock of {$product->sku} is now {$product->stock_on_hand}.");
    }
}
