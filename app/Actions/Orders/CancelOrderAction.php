<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Inventory\ReleaseOrderReservationsAction;
use App\Actions\Invoices\VoidInvoiceAction;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class CancelOrderAction
{
    public function __construct(
        private readonly ReleaseOrderReservationsAction $releaseReservations,
        private readonly VoidInvoiceAction $voidInvoice,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Cancel an order nothing was shipped from, free its stock and void its invoice.
     *
     * @throws InvalidStateTransitionException when something was shipped or the invoice is paid.
     */
    public function execute(User $actor, Order $order, ?string $reason): Order
    {
        return DB::transaction(function () use ($actor, $order, $reason): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $oldStatus = $order->status;
            $oldStatus->assertTransitionTo(OrderStatus::Cancelled);

            $invoice = Invoice::query()->where('order_id', $order->id)->lockForUpdate()->first();

            if ($invoice?->status === InvoiceStatus::Paid) {
                throw new InvalidStateTransitionException('A paid order cannot be cancelled.');
            }

            if ($invoice !== null && $invoice->status !== InvoiceStatus::Void) {
                $this->voidInvoice->execute($actor, $invoice, 'Order cancelled');
            }

            $this->releaseReservations->execute($order);
            $order->update([
                'status' => OrderStatus::Cancelled,
                'cancelled_at' => now(),
                'cancellation_reason' => $reason,
            ]);

            $this->auditLogger->record(
                'order.cancelled',
                $order,
                $actor,
                ['status' => $oldStatus->value],
                ['status' => OrderStatus::Cancelled->value],
                $reason === null ? null : ['reason' => $reason],
            );

            return $order;
        });
    }
}
