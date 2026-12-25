# ADR-008: Guarded Testing Control API (`/api/testing/*`) for `meridian-portal-e2e`

- **Status:** Accepted
- **Date:** 2026-12-25
- **Supersedes:** None
- **Amended:** 2026-12-25 — reset waits for running jobs and deletes only this app's Redis keys; the middleware checks the environment again.

## Context

`meridian-portal-e2e` is a planned, separate Git repository for Playwright tests. The specs are not written yet; this API and its scenarios are. It will treat `meridian-portal` as a black box. Writing reliable, fast Playwright specs for complex B2B invariants (such as a 5-unit stock race condition, a 30-minute reservation expiration, or cross-tenant invoice access) requires deterministic test state without:

1. Clicking through 10 setup forms in the UI before every test (slow and brittle), or
2. Sharing raw PostgreSQL credentials with `meridian-portal-e2e` (couples E2E tests to internal database schema details).

At the same time, test control endpoints must **never** exist or be reachable in `production`, `staging`, or regular `local` environments.

## Decision

1. **Conditional Route Registration:** Register `routes/testing.php` inside `bootstrap/app.php` **exclusively when `app()->environment('testing')`**:
   - Under `APP_ENV=production`, `APP_ENV=staging`, or `APP_ENV=local`, the `/api/testing/*` routes are not loaded into Laravel's route table at all (requests return standard `404`).
   - Do **not** cache routes from a `testing` environment into any production image (`Dockerfile` builds with `APP_ENV=production` and never runs `route:cache` under `testing`).
2. **Constant-Time Secret Middleware (`EnsureTestingSecret`):**
   - Requires non-empty `config('testing.secret')` (`TESTING_SECRET` env var) and verifies header `X-Testing-Secret` using `hash_equals()`.
   - Missing, empty, or mismatched secret returns `403 Forbidden`.
   - Returns `404` when `APP_ENV` is not `testing`, in case a route cache built there ends up elsewhere.
3. **Minimal Black-Box Endpoint Surface (`TestControlController`):**
   - `POST /api/testing/reset` — Truncates domain tables (`RESTART IDENTITY CASCADE`), clears private test storage (`invoices/`, `bulk-imports/`), waits up to 15s for running jobs, deletes this application's Redis keys (cache, locks, sessions, queues; never `FLUSHDB`, because a local Redis is shared), and runs `BasePortalSeeder`.
   - `POST /api/testing/seed-scenario` — Runs named deterministic scenario builders (`low_stock_race`, `pending_order_expiry`, `tiered_pricing`, `invoice_ready`, `bulk_import_ready`, `tenant_isolation`) accepting typed `overrides` and returning only domain identifiers (`emails`, `ids`, `skus`, `numbers`).
   - `POST /api/testing/expire-reservations` — Backdates `expires_at` on `active` holds (`optional product_id / order_id` filter) and invokes `ReleaseExpiredReservationsAction` synchronously so E2E verifies 30-minute expiry.
   - `POST /api/testing/expire-quotes` — Backdates `expires_at` on `approved` quotes (`optional quote_id`) and invokes `ExpireQuotesAction` synchronously.
4. **Strict Decoupling from Demo Mode:** Production's `APP_DEMO_MODE=true` (ADR-013) **never** enables `/api/testing/*`.

## Alternatives Considered

- **Direct PostgreSQL connection from `meridian-portal-e2e`:** Tightly couples QA code to internal table/column names and bypasses domain actions/seeders.
- **Playwright UI-only seeding:** Makes the tests much slower and race-condition/expiration specs flaky.

## Consequences

- **Positive:** Fast, deterministic E2E setup; zero database credential leakage; complete schema decoupling between `meridian-portal` and `meridian-portal-e2e`; impossible to expose in production.
- **Negative / Trade-off:** Scenario seeders must be maintained alongside domain schema changes (verified in CI by Pest feature tests on every PR).

## Verification & Enforcement

- Pest feature tests verify: missing/wrong `X-Testing-Secret` returns `403`, valid secret executes all endpoints and every scenario builder cleanly.
- CI Docker smoke test boots the production image (`APP_ENV=production`) against PostgreSQL 17 and asserts `POST /api/testing/reset` returns `404` even if `X-Testing-Secret` is supplied.
