<?php

declare(strict_types=1);

use App\Exceptions\BusinessRuleException;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureTestingSecret;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            if (app()->environment('testing')) {
                Route::prefix('api/testing')
                    ->name('testing.')
                    ->middleware(EnsureTestingSecret::class)
                    ->group(base_path('routes/testing.php'));
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only a reverse proxy can reach the app: Caddy in production, nginx in local development.
        $middleware->trustProxies(at: '*');

        // Signs a session out once its account's password has changed.
        $middleware->authenticateSessions();

        $middleware->web(append: [
            EnsureAccountIsActive::class,
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'role' => EnsureRole::class,
        ]);

        // Check the role before looking up the record, so a wrong role gets a 403 whether or not the ID exists.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureRole::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->dontReport(BusinessRuleException::class);

        $exceptions->render(function (BusinessRuleException $exception, Request $request): JsonResponse|RedirectResponse {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'error' => $exception->errorCode(),
                    'message' => $exception->getMessage(),
                    ...$exception->details(),
                ], $exception->status());
            }

            return back(303)->with(['error' => $exception->getMessage(), 'error_details' => $exception->details()]);
        });

        // Inertia cannot render a bare 429, so send the user back to the form with a message.
        $exceptions->render(function (ThrottleRequestsException $exception, Request $request): ?RedirectResponse {
            if (! $request->header('X-Inertia')) {
                return null;
            }

            $seconds = $exception->getHeaders()['Retry-After'] ?? 60;

            return back(303)->with('error', "Too many attempts. Try again in {$seconds} seconds.");
        });
    })->create();
