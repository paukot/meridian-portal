<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Orders\CancelOrderAction;
use App\Http\Requests\Orders\CancelOrderRequest;
use App\Models\Order;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

class CancelOrderController extends Controller
{
    public function __invoke(CancelOrderRequest $request, Order $order, #[CurrentUser] User $user, CancelOrderAction $action): RedirectResponse
    {
        $order = $action->execute($user, $order, $request->reason());

        return back(303)->with('success', "Order {$order->number} cancelled.");
    }
}
