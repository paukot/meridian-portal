<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Actions\Catalog\SyncVolumeTiersAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vendor\SyncVolumeTiersRequest;
use App\Models\Product;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

class ProductTiersController extends Controller
{
    public function __invoke(
        SyncVolumeTiersRequest $request,
        Product $product,
        #[CurrentUser] User $user,
        SyncVolumeTiersAction $action,
    ): RedirectResponse {
        $action->execute($user, $product, $request->discounts());

        return back(303)->with('success', 'Volume discounts saved.');
    }
}
