<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\Inventory\PromoteReservationsToCommittedAction;
use App\Actions\Invoices\IssueInvoiceForOrderAction;
use App\Enums\OrderStatus;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Company;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PortalNotifier;
use Illuminate\Support\Facades\DB;

class ConfirmOrderAction
{
    public function __construct(
        private readonly PromoteReservationsToCommittedAction $promoteReservations,
        private readonly IssueInvoiceForOrderAction $issueInvoice,
        private readonly AuditLogger $auditLogger,
        private readonly PortalNotifier $notifier,
    ) {}

    /**
     * Accept a direct order: its stock hold stops expiring and its invoice is created.
     *
     * Locks the company first. Its credit exposure moves from the order to the invoice, which a
     * checkout must not read halfway, and inserting the invoice needs the company row anyway:
     * waiting for it while holding the products could deadlock with a checkout.
     *
     * @throws InvalidStateTransitionException when the order is not waiting, or its hold ran out.
     */
    public function execute(User $actor, Order $order): Order
    {
        return DB::transaction(function () use ($actor, $order): Order {
            Company::query()->lockForUpdate()->findOrFail($order->company_id);
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $order->status->assertTransitionTo(OrderStatus::Confirmed);

            $this->promoteReservations->execute($order);
            $order->update([
                'status' => OrderStatus::Confirmed,
                'confirmed_by' => $actor->id,
                'confirmed_at' => now(),
            ]);
            $this->issueInvoice->createPending($actor, $order);

            $this->auditLogger->record(
                'order.confirmed',
                $order,
                $actor,
                ['status' => OrderStatus::PendingConfirmation->value],
                ['status' => OrderStatus::Confirmed->value],
            );
            $this->notifier->orderConfirmed($order);

            return $order;
        });
    }
}
