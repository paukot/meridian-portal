# ADR-004: Idempotent Order Submission & Quote Conversion

- **Status:** Accepted
- **Date:** 2026-12-25
- **Supersedes:** None
- **Amended:** 2026-12-25 — only `2xx`/`303` responses are stored; lock raised to 60s; key also stored on the order.

## Context

B2B buyers frequently double-click submit buttons or retry checkout requests over unstable corporate VPNs. Without strict idempotency on order-creating mutations (`POST /orders` and `POST /quotes/{quote}/convert`), network retries create duplicate orders, double-reserve finite warehouse inventory, and spawn duplicate invoices.

## Decision

Enforce mandatory `Idempotency-Key` protection via `App\Http\Middleware\EnsureIdempotency` on `POST /orders` and `POST /quotes/{quote}/convert`, combining **Redis in-flight locking** with **PostgreSQL durable replay storage**:

1. **Header Validation:** Reject missing, blank, or >128-character `Idempotency-Key` headers with `400 Bad Request` (`error: "missing_idempotency_key"`).
2. **Tenant Scoping:** Scope all keys by the authenticated buyer's `company_id` (`UNIQUE (company_id, key)`) so one company can never collide with or probe another company's responses.
3. **Canonical Request Fingerprinting:** Compute `request_hash = hash('sha256', $method . '|' . $path . '|' . json_encode($recursivelyKeySortedPayload))`.
4. **Redis In-Flight Lock:** Acquire `Cache::lock("idempotency:{$companyId}:{$key}", 60)` using non-blocking `get()` (`block(0)`). If another request with the same key is still executing, immediately return `409 Conflict` (`error: "idempotency_in_progress"`).
5. **PostgreSQL Replay Lookup:** Inside the lock, check `idempotency_keys` where `company_id = ? AND key = ? AND expires_at > NOW()`:
   - **Hit + matching `request_hash`:** Return the stored `response_status` and `response_body` with header `X-Idempotency-Replayed: true`.
   - **Hit + mismatched `request_hash`:** Return `409 Conflict` (`error: "idempotency_payload_mismatch"`).
   - **Miss:** Execute the controller/action. If the response status is `200–299` or `303`, persist the response into `idempotency_keys` with a 24-hour `expires_at` TTL. Never persist `4xx` or `5xx`: they create nothing, and stock or credit may have changed by the next attempt, so the same key stays safely retryable. An Inertia refusal is also a `303`, so responses with an attached exception (`$response->exception`) are never persisted either. The order transaction also writes the key to `orders.idempotency_key` (unique per company), so a crash before the response is stored still cannot create a second order.
6. **Release Lock in `finally`:** Always release the Redis lock on exit.
7. **Frontend Generation:** Vue checkout and quote-conversion views generate a fresh UUIDv4 `Idempotency-Key` via `crypto.randomUUID()` on mount/payload change and send it via Inertia request headers (`headers: { 'Idempotency-Key': key }`).
8. **Pruning:** Scheduled daily command `idempotency:prune` deletes rows with `expires_at <= NOW()`.

### Inertia & JSON Response Compatibility
- For API/JSON requests (`expectsJson()`), `EnsureIdempotency` replays the stored JSON body and status code directly.
- For Inertia requests (`X-Inertia: true`), successful order creation redirects to `/orders/{order}` (`303 See Other`); `EnsureIdempotency` stores the redirect target metadata (`{ "redirect": "/orders/123" }`) and replays a `303` redirect to the same order URL with `X-Idempotency-Replayed: true`, keeping browser double-submits seamless.

## Alternatives Considered

- **PostgreSQL-only unique insert without Redis lock:** Works for sequential retries, but two simultaneous requests arriving milliseconds apart race on the transaction before the first commits, causing raw unique-constraint exceptions or duplicate work before rollback.
- **Redis-only response caching:** Risks silent replay loss on Redis restarts or eviction. PostgreSQL guarantees ACID durability over the full 24-hour window.

## Consequences

- **Positive:** Double-clicks and network retries are completely safe; payload-reuse bugs surface explicitly as `409 Conflict`; cross-tenant key isolation is enforced at the schema level.
- **Negative / Trade-off:** Frontend forms must regenerate a new UUIDv4 key only when the user intentionally edits cart items (not on retries of the same submission).

## Verification & Enforcement

- PostgreSQL `UNIQUE (company_id, key)` constraint on `idempotency_keys`.
- Pest feature tests assert: missing header → `400`, duplicate identical request → replayed response + `X-Idempotency-Replayed: true` + only 1 order created, reused key with altered quantity → `409`, simulated in-flight Redis lock → `409`, `422` and `500` → not cached, and a retry after a lost response → the original order.
- `tests/Concurrency/OrderRacesTest.php` sends the same request twice at once and expects one order.
- End-to-end browser tests are planned in a separate repository (`meridian-portal-e2e`) and not written yet: they will cover double-submit and network retry in the browser.
