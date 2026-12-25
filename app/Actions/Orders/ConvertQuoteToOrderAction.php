<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Inventory\ReserveStockAction;
use App\Actions\Invoices\IssueInvoiceForOrderAction;
use App\Contracts\DocumentNumberGenerator;
use App\Enums\OrderStatus;
use App\Enums\PricingSource;
use App\Enums\QuoteStatus;
use App\Enums\ReservationStatus;
use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Company;
use App\Models\Order;
use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AuditLogger;
use App\Services\LinePricer;
use App\Services\PortalNotifier;
use Illuminate\Support\Facades\DB;

class ConvertQuoteToOrderAction
{
    public function __construct(
        private readonly LinePricer $linePricer,
        private readonly ReserveStockAction $reserveStock,
        private readonly IssueInvoiceForOrderAction $issueInvoice,
        private readonly DocumentNumberGenerator $numbers,
        private readonly AuditLogger $auditLogger,
        private readonly PortalNotifier $notifier,
    ) {}

    /**
     * Turn an approved quote into a confirmed, invoiced order at the prices the quote recorded.
     * The vendor already agreed, so neither the credit limit nor later catalog changes matter.
     *
     * @param  string  $idempotencyKey  A second call with the same key returns the first order (ADR-004).
     *
     * @throws InvalidStateTransitionException when the quote is not approved or no longer valid.
     * @throws InsufficientStockException
     * @throws IdempotencyConflictException when the key belongs to a different order.
     */
    public function execute(User $actor, Quote $quote, string $idempotencyKey): Order
    {
        return DB::transaction(function () use ($actor, $quote, $idempotencyKey): Order {
            $company = Company::query()->lockForUpdate()->findOrFail($quote->company_id);
            $existing = Order::query()->forCompany($company->id)->where('idempotency_key', $idempotencyKey)->first();

            if ($existing !== null) {
                return $existing->quote_id === $quote->id
                    ? $existing
                    : throw IdempotencyConflictException::payloadMismatch();
            }

            $quote = Quote::query()->lockForUpdate()->findOrFail($quote->id);
            $quote->status->assertTransitionTo(QuoteStatus::Converted);

            // The scheduler marks quotes as expired once a minute, so the status alone can lag.
            if ($quote->expires_at?->isFuture() !== true) {
                throw new InvalidStateTransitionException('This quote has expired.');
            }

            $this->linePricer->ensureCanTrade($company, Vendor::query()->sharedLock()->findOrFail($quote->vendor_id));

            $order = Order::query()->create([
                'number' => $this->numbers->nextOrderNumber(),
                'quote_id' => $quote->id,
                'idempotency_key' => $idempotencyKey,
                'placed_by' => $actor->id,
                'status' => OrderStatus::Confirmed,
                'confirmed_at' => now(),
                ...$quote->only([
                    'company_id', 'vendor_id', 'currency', 'tax_rate_bps', 'subtotal_cents', 'tax_cents', 'total_cents', 'notes',
                ]),
            ]);
            $this->reserveStock->execute($order, $this->lines($quote), ReservationStatus::Committed);
            $this->issueInvoice->createPending($actor, $order);
            $quote->update(['status' => QuoteStatus::Converted]);

            $this->auditLogger->record(
                'quote.converted',
                $quote,
                $actor,
                ['status' => QuoteStatus::Approved->value],
                ['status' => QuoteStatus::Converted->value],
                ['order' => $order->number],
            );
            $this->auditLogger->record('order.created', $order, $actor, null, [
                'status' => $order->status->value,
                'total_cents' => $order->total_cents,
            ], ['quote' => $quote->number]);
            $this->notifier->orderConfirmed($order);

            return $order;
        });
    }

    /**
     * @return list<array{product_id: int, sku_snapshot: string, name_snapshot: string, quantity: int, unit_price_cents: int, pricing_source: PricingSource, applied_rule_id: int|null, line_total_cents: int}>
     */
    private function lines(Quote $quote): array
    {
        $lines = $quote->items()->orderBy('id')->get()->map(fn (QuoteItem $item): array => [
            'product_id' => $item->product_id,
            'sku_snapshot' => $item->sku_snapshot,
            'name_snapshot' => $item->name_snapshot,
            'quantity' => $item->quantity,
            'unit_price_cents' => $item->unit_price_cents,
            'pricing_source' => $item->pricing_source,
            'applied_rule_id' => $item->applied_rule_id,
            'line_total_cents' => $item->line_total_cents,
        ]);

        return array_values($lines->all());
    }
}
