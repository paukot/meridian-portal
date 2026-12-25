<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\UpsertCompanyAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveCompanyRequest;
use App\Models\Company;
use App\Models\User;
use App\Services\CreditExposureCalculator;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Company::class);

        return Inertia::render('Admin/Companies/Index', [
            'companies' => Company::query()
                ->withCount('users')
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(25)
                ->through(fn (Company $company): array => $company->only([
                    'id', 'name', 'tax_id', 'currency', 'is_active', 'users_count', 'credit_limit_cents', 'auto_approve_within_credit',
                ])),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Company::class);

        return Inertia::render('Admin/Companies/Form', [
            'company' => null,
            'credit' => null,
            'currencies' => config()->array('meridian.currencies'),
        ]);
    }

    public function store(SaveCompanyRequest $request, #[CurrentUser] User $user, UpsertCompanyAction $action): RedirectResponse
    {
        $company = $action->execute($user, $request->toData());

        return redirect()->route('admin.companies.index')->with('success', "{$company->name} created.");
    }

    public function edit(Company $company, CreditExposureCalculator $creditExposure): Response
    {
        Gate::authorize('update', $company);

        return Inertia::render('Admin/Companies/Form', [
            'company' => [
                ...$company->only(['id', 'name', 'tax_id', 'currency', 'is_active', 'credit_limit_cents', 'auto_approve_within_credit']),
                'billing_address' => $company->billing_address_json,
                'is_currency_locked' => $company->hasTraded(),
            ],
            'credit' => $creditExposure->forCompany($company)->toArray(),
            'currencies' => config()->array('meridian.currencies'),
        ]);
    }

    public function update(SaveCompanyRequest $request, Company $company, #[CurrentUser] User $user, UpsertCompanyAction $action): RedirectResponse
    {
        $company = $action->execute($user, $request->toData(), $company);

        return redirect()->route('admin.companies.index')->with('success', "{$company->name} saved.");
    }
}
