<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Orders\ConvertQuoteToOrderAction;
use App\Http\Controllers\Concerns\RespondsWithPlacedOrder;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ConvertQuoteController extends Controller
{
    use RespondsWithPlacedOrder;

    public function __invoke(Request $request, Quote $quote, #[CurrentUser] User $user, ConvertQuoteToOrderAction $action): JsonResponse|RedirectResponse
    {
        Gate::authorize('convert', $quote);

        return $this->placedOrder($request, $action->execute($user, $quote, $request->header('Idempotency-Key', '')));
    }
}
