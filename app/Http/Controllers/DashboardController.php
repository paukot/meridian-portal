<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\QuoteStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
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
            'credit' => fn (): ?array => $user->company === null ? null : $creditExposure->forCompany($user->company)->toArray(),
            'quoteCounts' => fn (): ?array => $this->quoteCounts($user),
            'orderCounts' => fn (): ?array => $this->orderCounts($user),
            'invoiceCounts' => fn (): ?array => $user->company_id === null ? null : $this->invoiceCounts($user),
            'awaitingOrders' => fn (): ?array => $user->vendor_id === null ? null : $this->awaitingOrders($user),
            'lowStock' => fn (): ?array => $user->vendor_id === null ? null : $this->lowStock($user->vendor_id),
            'activeTotals' => fn (): ?array => $user->role === UserRole::FinanceAdmin ? [
                'vendors' => Vendor::query()->where('is_active', true)->count(),
                'companies' => Company::query()->where('is_active', true)->count(),
                'users' => User::query()->where('is_active', true)->count(),
            ] : null,
            'billing' => fn (): ?array => $user->role === UserRole::FinanceAdmin ? $this->billing() : null,
            'nearCreditLimit' => fn (): ?array => $user->role === UserRole::FinanceAdmin ? $this->nearCreditLimit($creditExposure) : null,
            'recentEvents' => fn (): ?array => $user->role === UserRole::FinanceAdmin ? $this->recentEvents() : null,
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

    /**
     * Open orders of the user's company or vendor, by status.
     *
     * @return array<string, int>|null Null for finance admins, who act on none.
     */
    private function orderCounts(User $user): ?array
    {
        if ($user->role === UserRole::FinanceAdmin) {
            return null;
        }

        $counts = [];

        foreach ([OrderStatus::PendingConfirmation, OrderStatus::Confirmed, OrderStatus::PartiallyFulfilled] as $status) {
            $counts[$status->value] = Order::query()->visibleTo($user)->where('status', $status)->count();
        }

        return $counts;
    }

    /**
     * @return array<string, int>
     */
    private function invoiceCounts(User $user): array
    {
        $counts = [];

        foreach ([InvoiceStatus::Issued, InvoiceStatus::Overdue] as $status) {
            $counts[$status->value] = Invoice::query()->visibleTo($user)->where('status', $status)->count();
        }

        return $counts;
    }

    /**
     * Totals of issued invoices. Currencies are never added together.
     *
     * @return list<array{currency: string, billed_cents: int, overdue_cents: int}>
     */
    private function billing(): array
    {
        $billed = $this->invoicedCents([InvoiceStatus::Issued, InvoiceStatus::Overdue, InvoiceStatus::Paid]);
        $overdue = $this->invoicedCents([InvoiceStatus::Overdue]);

        return array_map(fn (string $currency): array => [
            'currency' => $currency,
            'billed_cents' => $billed[$currency],
            'overdue_cents' => $overdue[$currency] ?? 0,
        ], array_keys($billed));
    }

    /**
     * @param  list<InvoiceStatus>  $statuses
     * @return array<string, int> Keyed by currency.
     */
    private function invoicedCents(array $statuses): array
    {
        $totals = Invoice::query()
            ->whereIn('status', $statuses)
            ->groupBy('currency')
            ->orderBy('currency')
            ->selectRaw('currency, SUM(total_cents) AS cents')
            ->pluck('cents', 'currency');

        return array_map(intval(...), $totals->all());
    }

    /**
     * Active companies that used most of their credit, the fullest first.
     *
     * @return list<array<string, mixed>>
     */
    private function nearCreditLimit(CreditExposureCalculator $creditExposure): array
    {
        $companies = Company::query()->where('is_active', true)->where('credit_limit_cents', '>', 0)->orderBy('name')->get();
        $exposures = $creditExposure->forCompanies($companies);
        $usedPercent = fn (Company $company): float => $exposures[$company->id]->exposureCents * 100 / $company->credit_limit_cents;

        $rows = $companies
            ->filter(fn (Company $company): bool => $usedPercent($company) >= config()->integer('meridian.credit_warning_percent'))
            ->sortByDesc($usedPercent)
            ->take(10)
            ->map(fn (Company $company): array => [
                ...$company->only(['id', 'name', 'currency', 'credit_limit_cents']),
                'exposure_cents' => $exposures[$company->id]->exposureCents,
            ]);

        return array_values($rows->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentEvents(): array
    {
        $events = AuditLog::query()->with('actor')->orderByDesc('id')->limit(8)->get()
            ->map(fn (AuditLog $log): array => [
                ...$log->only(['id', 'event', 'auditable_type', 'auditable_id']),
                'actor' => $log->actor?->name,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        return array_values($events->all());
    }

    /**
     * The orders that lose their stock hold first.
     *
     * @return list<array<string, mixed>>
     */
    private function awaitingOrders(User $user): array
    {
        $orders = Order::query()
            ->visibleTo($user)
            ->where('status', OrderStatus::PendingConfirmation)
            ->with('company')
            ->withHoldExpiry()
            ->orderBy('hold_expires_at')
            ->limit(5)
            ->get()
            ->map(fn (Order $order): array => [
                ...$order->only(['id', 'number', 'currency', 'total_cents']),
                'company' => $order->company->name,
                'hold_expires_at' => $order->hold_expires_at?->toIso8601String(),
            ]);

        return array_values($orders->all());
    }

    /**
     * @return list<array{id: int, sku: string, name: string, available: int}>
     */
    private function lowStock(int $vendorId): array
    {
        $products = Product::query()
            ->select('products.*')
            ->withHeldQuantity()
            ->forVendor($vendorId)
            ->where('is_active', true)
            ->lowOnStock(config()->integer('meridian.low_stock_threshold'))
            ->orderBy('sku')
            ->limit(10)
            ->get()
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'available' => max(0, $product->stock_on_hand - ($product->held_quantity ?? 0)),
            ]);

        return array_values($products->all());
    }
}
