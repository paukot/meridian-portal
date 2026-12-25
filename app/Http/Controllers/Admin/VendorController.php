<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\UpsertVendorAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveVendorRequest;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class VendorController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Vendor::class);

        return Inertia::render('Admin/Vendors/Index', [
            'vendors' => Vendor::query()
                ->withCount('users')
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(25)
                ->through(fn (Vendor $vendor): array => $vendor->only([
                    'id', 'name', 'tax_id', 'currency', 'is_active', 'users_count', 'slug', 'default_tax_rate_bps', 'default_payment_terms_days',
                ])),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Vendor::class);

        return Inertia::render('Admin/Vendors/Form', [
            'vendor' => null,
            'currencies' => config()->array('meridian.currencies'),
        ]);
    }

    public function store(SaveVendorRequest $request, #[CurrentUser] User $user, UpsertVendorAction $action): RedirectResponse
    {
        $vendor = $action->execute($user, $request->toData());

        return redirect()->route('admin.vendors.index')->with('success', "{$vendor->name} created.");
    }

    public function edit(Vendor $vendor): Response
    {
        Gate::authorize('update', $vendor);

        return Inertia::render('Admin/Vendors/Form', [
            'vendor' => [
                ...$vendor->only(['id', 'name', 'tax_id', 'currency', 'is_active', 'slug', 'default_tax_rate_bps', 'default_payment_terms_days']),
                'billing_address' => $vendor->billing_address_json,
                'is_currency_locked' => $vendor->products()->exists(),
            ],
            'currencies' => config()->array('meridian.currencies'),
        ]);
    }

    public function update(SaveVendorRequest $request, Vendor $vendor, #[CurrentUser] User $user, UpsertVendorAction $action): RedirectResponse
    {
        $vendor = $action->execute($user, $request->toData(), $vendor);

        return redirect()->route('admin.vendors.index')->with('success', "{$vendor->name} saved.");
    }
}
