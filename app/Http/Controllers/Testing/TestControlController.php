<?php

declare(strict_types=1);

namespace App\Http\Controllers\Testing;

use App\Actions\Testing\ForceQuoteExpiryAction;
use App\Actions\Testing\ForceReservationExpiryAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Testing\ExpireQuotesRequest;
use App\Http\Requests\Testing\ExpireReservationsRequest;
use App\Http\Requests\Testing\SeedScenarioRequest;
use App\Services\PortalResetter;
use Illuminate\Http\JsonResponse;

/**
 * Lets the meridian-portal-e2e suite set up state without knowing the database schema (ADR-008).
 */
class TestControlController extends Controller
{
    public function reset(PortalResetter $resetter): JsonResponse
    {
        $resetter->reset();

        return response()->json(['status' => 'reset_complete']);
    }

    public function seedScenario(SeedScenarioRequest $request): JsonResponse
    {
        return response()->json($request->scenario()->builder()->build($request->overrides()), 201);
    }

    public function expireReservations(ExpireReservationsRequest $request, ForceReservationExpiryAction $action): JsonResponse
    {
        $expired = $action->execute($request->orderId(), $request->productId());

        return response()->json([
            'expired_reservations' => $expired->reservations,
            'expired_orders' => $expired->orders,
        ]);
    }

    public function expireQuotes(ExpireQuotesRequest $request, ForceQuoteExpiryAction $action): JsonResponse
    {
        return response()->json(['expired_quotes' => $action->execute($request->quoteId())]);
    }
}
