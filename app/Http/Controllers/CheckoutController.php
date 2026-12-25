<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Order;
use App\Models\User;
use App\Models\Vendor;
use App\Services\BuyerCatalog;
use App\Services\CreditExposureCalculator;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CheckoutController extends Controller
{
    public function __invoke(Request $request, #[CurrentUser] User $user, BuyerCatalog $catalog, CreditExposureCalculator $creditExposure): Response
    {
        Gate::authorize('create', Order::class);

        $company = Company::query()->findOrFail($user->company_id);
        $vendors = $catalog->vendors($company);
        $vendor = $vendors->firstWhere('id', $request->integer('vendor_id'));

        return Inertia::render('Checkout/Index', [
            'vendors' => $vendors->map(fn (Vendor $vendor): array => $vendor->only(['id', 'name'])),
            'vendor' => $vendor?->only(['id', 'name', 'currency', 'default_tax_rate_bps']),
            'products' => fn (): array => $vendor === null ? [] : $catalog->products($company, $vendor),
            'credit' => fn (): array => $creditExposure->forDirectOrder($company)->toArray(),
            'holdMinutes' => config()->integer('meridian.reservation_minutes'),
        ]);
    }
}
