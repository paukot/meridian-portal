<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\QuoteStatus;
use App\Enums\UserRole;
use App\Models\Company;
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
            'credit' => $user->company === null ? null : $creditExposure->forCompany($user->company)->toArray(),
            'quoteCounts' => $this->quoteCounts($user),
            'orderCounts' => $this->orderCounts($user),
            'awaitingOrders' => $user->vendor_id === null ? null : $this->awaitingOrders($user),
            'lowStock' => $user->vendor_id === null ? null : $this->lowStock($user->vendor_id),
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
