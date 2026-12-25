<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\QuoteStatus;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\Quote;
use App\Models\User;
use App\Models\Vendor;
use App\Services\CreditExposureCalculator;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(#[CurrentUser] User $user, CreditExposureCalculator $creditExposure): Response
    {
        return Inertia::render('Dashboard/Index', [
            'company' => $user->company?->only(['name', 'currency', 'credit_limit_cents', 'auto_approve_within_credit']),
            'vendor' => $user->vendor?->only(['name', 'currency', 'default_tax_rate_bps', 'default_payment_terms_days']),
            'credit' => $user->company === null ? null : $creditExposure->forCompany($user->company)->toArray(),
            'quoteCounts' => $this->quoteCounts($user),
            'activeTotals' => $user->role === UserRole::FinanceAdmin ? [
                'vendors' => Vendor::query()->where('is_active', true)->count(),
                'companies' => Company::query()->where('is_active', true)->count(),
                'users' => User::query()->where('is_active', true)->count(),
            ] : null,
        ]);
    }

    /**
     * The quotes waiting for this user, by status.
     *
     * @return array<string, int>|null Null for finance admins, who act on none.
     */
    private function quoteCounts(User $user): ?array
    {
        $statuses = match ($user->role) {
            UserRole::Buyer => [QuoteStatus::Draft, QuoteStatus::Approved],
            UserRole::VendorManager => [QuoteStatus::Submitted],
            UserRole::FinanceAdmin => [],
        };

        if ($statuses === []) {
            return null;
        }

        $counts = [];

        foreach ($statuses as $status) {
            $counts[$status->value] = Quote::query()->visibleTo($user)->where('status', $status)->count();
        }

        return $counts;
    }
}
