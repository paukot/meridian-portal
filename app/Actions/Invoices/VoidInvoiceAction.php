<?php

declare(strict_types=1);

namespace App\Actions\Invoices;

use App\Actions\Inventory\ReleaseOrderReservationsAction;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class VoidInvoiceAction
{
    public function __construct(
        private readonly ReleaseOrderReservationsAction $releaseReservations,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Void the invoice. A partly shipped order can then neither ship the rest nor be cancelled, so
     * its open stock is freed here. An unshipped order keeps its stock until it is cancelled.
     *
     * @throws InvalidStateTransitionException when the invoice is paid or already void.
     */
    public function execute(User $actor, Invoice $invoice, string $reason): Invoice
    {
        return DB::transaction(function () use ($actor, $invoice, $reason): Invoice {
            // The order comes first, as for shipping and cancelling.
            $order = Order::query()->lockForUpdate()->findOrFail($invoice->order_id);
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
            $oldStatus = $invoice->status;
            $oldStatus->assertTransitionTo(InvoiceStatus::Void);

            $invoice->update(['status' => InvoiceStatus::Void, 'voided_at' => now(), 'void_reason' => $reason]);

            if ($order->status === OrderStatus::PartiallyFulfilled) {
                $this->releaseReservations->execute($order);
            }

            $this->auditLogger->record(
                'invoice.voided',
                $invoice,
                $actor,
                ['status' => $oldStatus->value],
                ['status' => InvoiceStatus::Void->value],
                ['reason' => $reason],
            );

            return $invoice;
        });
    }
}
