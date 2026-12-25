<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Orders\ConfirmOrderAction;
use App\Models\Order;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class ConfirmOrderController extends Controller
{
    public function __invoke(Order $order, #[CurrentUser] User $user, ConfirmOrderAction $action): RedirectResponse
    {
        Gate::authorize('confirm', $order);

        $order = $action->execute($user, $order);

        return back(303)->with('success', "Order {$order->number} confirmed.");
    }
}
