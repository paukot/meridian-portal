<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Orders\CreateShipmentAction;
use App\Http\Requests\Orders\CreateShipmentRequest;
use App\Models\Order;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

class CreateShipmentController extends Controller
{
    public function __invoke(CreateShipmentRequest $request, Order $order, #[CurrentUser] User $user, CreateShipmentAction $action): RedirectResponse
    {
        $shipment = $action->execute($user, $order, $request->toData());

        return back(303)->with('success', "Shipment {$shipment->number} recorded.");
    }
}
