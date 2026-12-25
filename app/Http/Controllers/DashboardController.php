<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(#[CurrentUser] User $user): Response
    {
        return Inertia::render('Dashboard/Index', [
            'company' => $user->company?->only(['name', 'currency', 'credit_limit_cents', 'auto_approve_within_credit']),
            'vendor' => $user->vendor?->only(['name', 'currency', 'default_tax_rate_bps', 'default_payment_terms_days']),
            'activeTotals' => $user->role === UserRole::FinanceAdmin ? [
                'vendors' => Vendor::query()->where('is_active', true)->count(),
                'companies' => Company::query()->where('is_active', true)->count(),
                'users' => User::query()->where('is_active', true)->count(),
            ] : null,
        ]);
    }
}
