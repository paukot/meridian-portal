<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\IdempotencyConflictException;
use App\Exceptions\MissingIdempotencyKeyException;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a client safely repeat a request that creates an order (ADR-004). Use after `role:buyer`,
 * because keys belong to a company.
 */
class EnsureIdempotency
{
    /**
     * Longer than any request may run, so a lock never ends while its request is still working.
     */
    private const int LOCK_SECONDS = 60;

    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws MissingIdempotencyKeyException
     * @throws IdempotencyConflictException
     */
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key', '');

        if (preg_match('/\A[\x21-\x7E]{1,128}\z/', $key) !== 1) {
            throw new MissingIdempotencyKeyException;
        }

        $companyId = (int) $request->user()?->company_id;
        $lock = Cache::lock("idempotency:{$companyId}:{$key}", self::LOCK_SECONDS);

        if (! $lock->get()) {
            throw IdempotencyConflictException::inProgress();
        }

        try {
            return $this->replayOrRun($request, $next, $companyId, $key);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws IdempotencyConflictException
     */
    private function replayOrRun(Request $request, Closure $next, int $companyId, string $key): Response
    {
        $hash = $this->hash($request);
        $stored = IdempotencyKey::query()
            ->forCompany($companyId)
            ->where('key', $key)
            ->where('expires_at', '>', now())
            ->first();

        if ($stored !== null) {
            return $stored->request_hash === $hash
                ? $this->replay($stored)
                : throw IdempotencyConflictException::payloadMismatch();
        }

        $response = $next($request);
        $body = $this->storableBody($response);

        if ($body !== null) {
            IdempotencyKey::query()->updateOrCreate(['company_id' => $companyId, 'key' => $key], [
                'request_hash' => $hash,
                'response_status' => $response->getStatusCode(),
                'response_body' => $body,
                'expires_at' => now()->addHours(config()->integer('meridian.idempotency_hours')),
            ]);
        }

        return $response;
    }

    private function replay(IdempotencyKey $stored): Response
    {
        $redirect = $stored->response_body['redirect'] ?? null;

        $response = $stored->response_status === Response::HTTP_SEE_OTHER && is_string($redirect)
            ? redirect($redirect, Response::HTTP_SEE_OTHER)
            : response()->json($stored->response_body, $stored->response_status);

        $response->headers->set('X-Idempotency-Replayed', 'true');

        return $response;
    }

    /**
     * What to store, or null for a refusal or failure. Those create nothing, so the same key must
     * stay usable. A refused Inertia request is also a 303; only the attached exception shows it.
     *
     * @return array<string, mixed>|null
     */
    private function storableBody(Response $response): ?array
    {
        if ($response instanceof RedirectResponse) {
            return $response->exception === null && $response->getStatusCode() === Response::HTTP_SEE_OTHER
                ? ['redirect' => parse_url($response->getTargetUrl(), PHP_URL_PATH)]
                : null;
        }

        return $response instanceof JsonResponse && $response->exception === null && $response->isSuccessful()
            ? (array) $response->getData(true)
            : null;
    }

    private function hash(Request $request): string
    {
        $payload = json_encode($this->sortKeys($request->except('_token')), JSON_THROW_ON_ERROR);

        return hash('sha256', "{$request->method()}|{$request->path()}|{$payload}");
    }

    /**
     * Sorts object keys at every level and keeps the order of lists.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private function sortKeys(array $values): array
    {
        if (! array_is_list($values)) {
            ksort($values);
        }

        return array_map(fn (mixed $value): mixed => is_array($value) ? $this->sortKeys($value) : $value, $values);
    }
}
