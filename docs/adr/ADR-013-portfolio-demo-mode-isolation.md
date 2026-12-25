# ADR-013: Public Portfolio Demo Mode Strictly Isolated From `/api/testing/*`

- **Status:** Accepted
- **Date:** 2026-12-25
- **Supersedes:** None
- **Amended:** 2026-12-25 — seeders must run without dev dependencies; the demo's pending order is held for 25 hours; the reset ends all sessions; visitors may start a reset themselves, at most once per 30 minutes; demo accounts are read-only; leaving demo mode in production deactivates the demo accounts.

## Context

`meridian-portal` is both an engineering showcase and a live deployed web application on the KVM server where reviewers, recruiters, and engineers can interactively test multi-role B2B workflows (Buyer A, Buyer B, Vendor Manager, Finance Admin). Without a guided Demo Mode and automated reset:

1. Visitors cannot sign in easily (B2B portals disable public self-registration).
2. Visitors testing cancellations, stock exhaustion, or CRUD mutations leave the live instance cluttered or out of stock for the next visitor.

However, Demo Mode runs in `APP_ENV=production` on the public internet, whereas `/api/testing/*` (ADR-008) performs arbitrary destructive resets and arbitrary scenario seeding intended solely for `APP_ENV=testing`. Conflating the two would create a severe security flaw.

## Decision

Implement a dedicated, bounded **Portfolio Demo Mode** gated strictly by `config('meridian.demo_mode')` (`APP_DEMO_MODE=true`), completely independent from `/api/testing/*`:

1. **Configuration Flags (`.env.docker.example`):**
   - `APP_DEMO_MODE=true` — Enables demo login panel, top demo banner, and nightly reset eligibility.
   - `DEMO_RESET_ENABLED=true` — Turns on the nightly reset, and lets any signed-in demo visitor wipe the data with "Reset now", once per 30 minutes (item 5).
   - `DEMO_RESET_AT=03:30` — UTC time for daily scheduled reset via `routes/console.php`.
2. **One-Click Role Switcher on `/login` (`POST /demo-login`):**
   - Registered/enabled **only** when `config('meridian.demo_mode') === true` (returns `404` when `APP_DEMO_MODE=false`).
   - Accepts only an allow-listed demo persona slug (`buyer_a`, `buyer_b`, `vendor_manager`, `finance_admin`)—never arbitrary user IDs or email addresses—and authenticates that seeded demo account with rate limiting (`throttle:20,1`).
   - Top navigation displays a subtle persistent Demo Banner showing the active persona, next scheduled reset time (`DEMO_RESET_AT UTC`), and a quick "Switch Demo Role" button back to `/login` (or inline switch for demo accounts).
3. **Rich Seeded Demo Dataset (`DemoPortalSeeder`):**
   - Layered on top of `BasePortalSeeder` (`Vendors`, `Companies`, 4 demo users, products with base/volume tiers/custom price lists, sample draft/submitted/approved quotes, a pending confirmation order, a confirmed partially-shipped order, an issued PDF invoice, an overdue invoice, and a completed CSV import with warnings) so every screen looks realistic immediately after deploy/reset. Seeders use fixed data, never factories or `fake()`, because the production image has no dev dependencies.
4. **Nightly Scheduled Reset (`php artisan app:demo-reset`):**
   - Refuses to execute unless `config('meridian.demo_mode') === true` (or `--force` on CLI).
   - Acquires an exclusive Redis lock (`Cache::lock('meridian:demo-reset', 120)`).
   - Truncates domain tables (`RESTART IDENTITY CASCADE`), cleans private generated files (`invoices/`, `bulk-imports/`), clears application cache keys and all sessions (user IDs are reused, so an old session could belong to someone else), runs `BasePortalSeeder` + `DemoPortalSeeder`, and dispatches PDF generation for seeded issued invoices synchronously during reset so downloads work immediately at `03:31`.
5. **Visitor-Triggered Reset (`POST /demo-reset`):**
   - A "Reset now" button in the demo banner runs the same `app:demo-reset` command. It needs a signed-in session, and returns `404` unless both `APP_DEMO_MODE` and `DEMO_RESET_ENABLED` are true.
   - One cooldown is shared by all visitors: one reset per 30 minutes (`meridian.demo_reset_cooldown_minutes`). The dialog says that everyone is logged out.
6. **Read-Only Demo Accounts:** While demo mode is on, `UserPolicy::update` refuses changes to the four demo accounts, so a visitor signed in as Finance Admin cannot lock everyone else out. New users can still be created and edited.
7. **Leaving Demo Mode:**
   - The seeded accounts have a public password. In production with demo mode off, `app:bootstrap` (every container start) deactivates the four demo accounts and records it in the audit log.
   - Accounts that visitors created, and the data they entered, are not touched. **The database must be emptied before real customers use the portal.** `app:create-admin` then creates the first finance admin.
8. **Hard Security Boundary:**
   - `APP_DEMO_MODE=true` **never** registers `/api/testing/*` routes (which remain strictly gated on `app()->environment('testing')`).
   - `POST /demo-login` cannot sign in to accounts outside the demo list. The only destructive demo route is `POST /demo-reset`, which can only restore the seeded demo data.
   - `compose.testing.yml` always forces `APP_DEMO_MODE=false` so E2E tests test real authentication flows without demo banners interfering.

## Alternatives Considered

- **Nightly reset only:** This was the first version of this decision, because a reset button lets one visitor interrupt another. In practice a visitor who finds the demo used up or out of stock would have to wait until the next night. The shared cooldown limits the interruption to once per 30 minutes, which is acceptable for a demo.
- **A reset limit per visitor:** Does not help. Anyone can open a new session, and each reset affects everybody.
- **Static credentials printed in README only:** Adds friction for reviewers switching between Buyer A, Buyer B, Vendor Manager, and Finance Admin to experience multi-tenant B2B flows.

## Consequences

- **Positive:** Frictionless multi-role live portfolio walkthrough; self-healing nightly data state; zero compromise of production security boundaries.
- **Negative / Trade-off:** A visitor can still interrupt others once per 30 minutes, and text typed into products or companies stays visible until the next reset.
- **Negative / Trade-off:** `DemoPortalSeeder` must be kept synchronized with migrations (tested in Pest CI to guarantee nightly resets never fail silently in production).

## Verification & Enforcement

- Pest feature tests assert: `POST /demo-login` returns `404` when `APP_DEMO_MODE=false`, authenticates only allow-listed personas when `APP_DEMO_MODE=true`, rejects invalid persona slugs with `422`, and `app:demo-reset` completes cleanly and regenerates readable PDF invoices. `POST /demo-reset` returns `404` when either flag is off and refuses a second reset within the cooldown, and demo accounts cannot be edited while demo mode is on.
- CI Docker smoke test asserts `APP_ENV=production` + `APP_DEMO_MODE=true` still returns `404` for `/api/testing/reset`.
