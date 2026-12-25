<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Inventory\ReserveStockAction;
use App\Contracts\DocumentNumberGenerator;
use App\Data\RequestedLinesData;
use App\Enums\OrderStatus;
use App\Enums\ReservationStatus;
use App\Exceptions\CreditLimitExceededException;
use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\InsufficientStockException;
use App\Models\Company;
use App\Models\Order;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AuditLogger;
use App\Services\CreditExposureCalculator;
use App\Services\LinePricer;
use Illuminate\Support\Facades\DB;

class PlaceDirectOrderAction
{
    public function __construct(
        private readonly LinePricer $linePricer,
        private readonly CreditExposureCalculator $creditExposure,
        private readonly ReserveStockAction $reserveStock,
        private readonly DocumentNumberGenerator $numbers,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Order at current prices and hold the stock until the vendor confirms. No vendor reviewed it,
     * so unlike a quote it may never go over the credit limit. The company lock makes orders of
     * one company take turns, so two cannot use the same credit.
     *
     * @param  string  $idempotencyKey  A second call with the same key returns the first order (ADR-004).
     *
     * @throws CreditLimitExceededException
     * @throws InsufficientStockException
     * @throws IdempotencyConflictException when the key belongs to a different order.
     */
    public function execute(User $actor, Company $company, Vendor $vendor, RequestedLinesData $data, string $idempotencyKey): Order
    {
        return DB::transaction(function () use ($actor, $company, $vendor, $data, $idempotencyKey): Order {
            $company = Company::query()->lockForUpdate()->findOrFail($company->id);
            $existing = Order::query()->forCompany($company->id)->where('idempotency_key', $idempotencyKey)->first();

            if ($existing !== null) {
                return $this->isSameOrder($existing, $vendor, $data)
                    ? $existing
                    : throw IdempotencyConflictException::payloadMismatch();
            }

            $vendor = Vendor::query()->sharedLock()->findOrFail($vendor->id);
            $priced = $this->linePricer->price($company, $vendor, $data->quantities);
            $credit = $this->creditExposure->forDirectOrder($company);

            if (! $credit->allows($priced->totalCents)) {
                throw new CreditLimitExceededException($credit->limitCents, $credit->exposureCents, $priced->totalCents);
            }

            $order = Order::query()->create([
                'number' => $this->numbers->nextOrderNumber(),
                'company_id' => $company->id,
                'vendor_id' => $vendor->id,
                'idempotency_key' => $idempotencyKey,
                'placed_by' => $actor->id,
                'status' => OrderStatus::PendingConfirmation,
                'notes' => $data->notes,
                ...$priced->totals(),
            ]);
            $this->reserveStock->execute($order, $priced->lines, ReservationStatus::Active);

            $this->auditLogger->record('order.created', $order, $actor, null, [
                'status' => $order->status->value,
                'total_cents' => $order->total_cents,
            ]);

            return $order;
        });
    }

    private function isSameOrder(Order $order, Vendor $vendor, RequestedLinesData $data): bool
    {
        $ordered = $order->items()->pluck('quantity', 'product_id')->all();
        $requested = $data->quantities;
        ksort($ordered);
        ksort($requested);

        return $order->quote_id === null && $order->vendor_id === $vendor->id && $ordered === $requested;
    }
}
