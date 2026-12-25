<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Orders\PlaceDirectOrderAction;
use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Http\Controllers\Concerns\RespondsWithPlacedOrder;
use App\Http\Requests\Orders\IndexOrdersRequest;
use App\Http\Requests\Orders\PlaceOrderRequest;
use App\Models\Company;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Shipment;
use App\Models\ShipmentItem;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    use RespondsWithPlacedOrder;

    public function index(IndexOrdersRequest $request, #[CurrentUser] User $user): Response
    {
        $status = $request->enum('status', OrderStatus::class);
        $search = $request->string('search')->trim()->toString();

        return Inertia::render('Orders/Index', [
            'orders' => Order::query()
                ->visibleTo($user)
                ->with(['company', 'vendor'])
                ->withHoldExpiry()
                ->when($status, fn (Builder $query, OrderStatus $status) => $query->where('status', $status))
                ->when($search !== '', fn (Builder $query) => $query->search($search))
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (Order $order): array => [
                    ...$order->only(['id', 'number', 'status', 'currency', 'total_cents', 'notes']),
                    'company' => $order->company->only(['id', 'name']),
                    'vendor' => $order->vendor->only(['id', 'name']),
                    'hold_expires_at' => $order->hold_expires_at?->toIso8601String(),
                    'created_at' => $order->created_at?->toIso8601String(),
                ]),
            'filters' => ['status' => $status?->value, 'search' => $search],
        ]);
    }

    public function store(PlaceOrderRequest $request, #[CurrentUser] User $user, PlaceDirectOrderAction $action): JsonResponse|RedirectResponse
    {
        $order = $action->execute(
            $user,
            Company::query()->findOrFail($user->company_id),
            $request->vendor(),
            $request->toData(),
            $request->header('Idempotency-Key', ''),
        );

        return $this->placedOrder($request, $order);
    }

    public function show(Order $order, #[CurrentUser] User $user): Response
    {
        Gate::authorize('view', $order);

        return Inertia::render('Orders/Show', [
            'order' => fn (): array => $this->orderDetails($order),
            'can' => function () use ($order, $user): array {
                $order->loadMissing('invoice');
                $isShippable = in_array($order->status, [OrderStatus::Confirmed, OrderStatus::PartiallyFulfilled], true)
                    && $order->invoice?->status !== InvoiceStatus::Void;

                return [
                    'confirm' => $order->status->canTransitionTo(OrderStatus::Confirmed) && $user->can('confirm', $order),
                    'ship' => $isShippable && $user->can('ship', $order),
                    'cancel' => $order->status->canTransitionTo(OrderStatus::Cancelled)
                        && $order->invoice?->status !== InvoiceStatus::Paid
                        && $user->can('cancel', $order),
                ];
            },
            'timeline' => fn (): array => $order->timeline(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function orderDetails(Order $order): array
    {
        $order->loadMissing([
            'items.stockReservation', 'company', 'vendor', 'quote', 'invoice', 'placedBy', 'confirmedBy',
            'shipments.items', 'shipments.shippedBy',
        ]);
        $items = $order->items->sortBy('id')->values();
        $skus = $items->pluck('sku_snapshot', 'id');

        return [
            ...$order->only([
                'id', 'number', 'status', 'currency', 'tax_rate_bps', 'subtotal_cents', 'tax_cents', 'total_cents',
                'notes', 'cancellation_reason',
            ]),
            'company' => $order->company->only(['id', 'name']),
            'vendor' => $order->vendor->only(['id', 'name']),
            'quote' => $order->quote?->only(['id', 'number']),
            'placed_by' => $order->placedBy->name,
            'confirmed_by' => $order->confirmedBy?->name,
            'hold_expires_at' => $order->status === OrderStatus::PendingConfirmation
                ? $items->first()?->stockReservation?->expires_at?->toIso8601String()
                : null,
            'items' => $items->map(fn (OrderItem $item): array => [
                ...$item->only([
                    'id', 'sku_snapshot', 'name_snapshot', 'quantity', 'fulfilled_quantity', 'unit_price_cents',
                    'pricing_source', 'line_total_cents',
                ]),
                'reservation_status' => $item->stockReservation?->status,
            ]),
            'invoice' => $order->invoice === null ? null : [
                ...$order->invoice->only(['id', 'invoice_number', 'status', 'total_cents']),
                'has_pdf' => $order->invoice->pdf_path !== null,
                'due_at' => $order->invoice->due_at?->toIso8601String(),
            ],
            'shipments' => $order->shipments->sortBy('id')->values()->map(fn (Shipment $shipment): array => [
                ...$shipment->only(['id', 'number', 'carrier', 'tracking_number', 'notes']),
                'shipped_by' => $shipment->shippedBy->name,
                'shipped_at' => $shipment->shipped_at->toIso8601String(),
                'items' => $shipment->items->sortBy('order_item_id')->values()->map(fn (ShipmentItem $item): array => [
                    'sku' => $skus->get($item->order_item_id),
                    'quantity' => $item->quantity,
                ]),
            ]),
        ];
    }
}
