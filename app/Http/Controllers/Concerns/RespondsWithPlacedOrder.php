<?php

declare(strict_types=1);

namespace App\Http\Controllers\Concerns;

use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

trait RespondsWithPlacedOrder
{
    /**
     * EnsureIdempotency stores either response and gives it again when the request is repeated.
     */
    protected function placedOrder(Request $request, Order $order): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json($order->only(['id', 'number', 'status', 'currency', 'total_cents']), 201);
        }

        return redirect()->route('orders.show', $order, 303)->with('success', "Order {$order->number} placed.");
    }
}
