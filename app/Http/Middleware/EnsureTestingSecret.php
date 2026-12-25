<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTestingSecret
{
    /**
     * Guard the endpoints that wipe the database. The routes only exist in the testing environment;
     * checking it again here covers a route cache that was built there and shipped elsewhere.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app()->environment('testing'), 404);

        $secret = config('testing.secret');
        $isValid = is_string($secret)
            && $secret !== ''
            && hash_equals($secret, (string) $request->header('X-Testing-Secret'));

        abort_unless($isValid, 403);

        return $next($request);
    }
}
