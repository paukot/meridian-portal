<?php

declare(strict_types=1);

use App\Data\StockShortageData;
use App\Enums\QuoteStatus;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\CreditLimitExceededException;
use App\Exceptions\CurrencyMismatchException;
use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\InsufficientStockException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Response;

it('renders JSON for API clients', function (Closure $refuse, int $status, array $payload): void {
    Route::middleware('web')->post('/_test/refuse', $refuse);

    $this->postJson('/_test/refuse')->assertStatus($status)->assertExactJson($payload);
})->with([
    'stock shortage' => [
        fn () => throw new InsufficientStockException([new StockShortageData(14, 'VALVE-200', 4, 1)]),
        422,
        [
            'error' => 'insufficient_stock',
            'message' => 'Insufficient stock for one or more requested items.',
            'shortages' => [['product_id' => 14, 'sku' => 'VALVE-200', 'requested' => 4, 'available' => 1]],
        ],
    ],
    'credit limit' => [
        fn () => throw new CreditLimitExceededException(500_000, 420_000, 150_000),
        422,
        [
            'error' => 'credit_limit_exceeded',
            'message' => 'Direct order exceeds company credit limit. Submit a quote for vendor approval.',
            'credit_limit_cents' => 500_000,
            'current_exposure_cents' => 420_000,
            'requested_cents' => 150_000,
            'available_credit_cents' => 80_000,
        ],
    ],
    'exposure already over the limit' => [
        fn () => throw new CreditLimitExceededException(500_000, 600_000, 1),
        422,
        [
            'error' => 'credit_limit_exceeded',
            'message' => 'Direct order exceeds company credit limit. Submit a quote for vendor approval.',
            'credit_limit_cents' => 500_000,
            'current_exposure_cents' => 600_000,
            'requested_cents' => 1,
            'available_credit_cents' => 0,
        ],
    ],
    'currency mismatch' => [
        fn () => throw new CurrencyMismatchException('USD', 'EUR'),
        422,
        [
            'error' => 'currency_mismatch',
            'message' => 'This vendor bills in EUR, but your company trades in USD.',
            'company_currency' => 'USD',
            'vendor_currency' => 'EUR',
        ],
    ],
    'invalid transition' => [
        fn () => QuoteStatus::Rejected->assertTransitionTo(QuoteStatus::Converted),
        409,
        [
            'error' => 'invalid_state_transition',
            'message' => 'Cannot transition quote from "rejected" to "converted".',
        ],
    ],
    'reused idempotency key' => [
        fn () => throw IdempotencyConflictException::payloadMismatch(),
        409,
        [
            'error' => 'idempotency_payload_mismatch',
            'message' => 'Idempotency key was already used with a different request payload.',
        ],
    ],
    'request still running' => [
        fn () => throw IdempotencyConflictException::inProgress(),
        409,
        [
            'error' => 'idempotency_in_progress',
            'message' => 'A request with this idempotency key is still being processed.',
        ],
    ],
]);

it('sends Inertia users back with the message', function (): void {
    Route::middleware('web')->post('/_test/refuse', fn () => throw new InsufficientStockException([]));

    $this->from('/login')
        ->post('/_test/refuse', [], ['X-Inertia' => 'true'])
        ->assertStatus(303)
        ->assertRedirect('/login')
        ->assertSessionHas('error', 'Insufficient stock for one or more requested items.');
});

/*
 * EnsureIdempotency will store 303 responses. A refusal is a 303 too, so the attached exception is
 * what tells the two apart.
 */
it('attaches the exception to the redirect that middleware sees', function (): void {
    $seen = null;

    Route::aliasMiddleware('spy', function (Request $request, Closure $next) use (&$seen): Response {
        $response = $next($request);
        $seen = $response->exception;

        return $response;
    });
    Route::middleware(['web', 'spy'])->post('/_test/refuse', fn () => throw new InsufficientStockException([]));

    $this->post('/_test/refuse')->assertStatus(303);

    expect($seen)->toBeInstanceOf(InsufficientStockException::class);
});

it('does not report refusals as errors', function (): void {
    Exceptions::fake();
    Route::middleware('web')->post('/_test/refuse', fn () => throw new InsufficientStockException([]));

    $this->postJson('/_test/refuse')->assertUnprocessable();

    Exceptions::assertNotReported(BusinessRuleException::class);
    Exceptions::assertNothingReported();
});
