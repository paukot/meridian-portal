# 01 — Architecture & System Design

## 1. Product Mission & Architectural Goals

**Meridian B2B** (`meridian-portal`) is a multi-vendor wholesale ordering and procurement portal modeled on real-world B2B commerce operations: negotiated customer-specific price lists, tiered volume discounts, company credit exposure limits with opt-in quote auto-approval, hybrid direct/quote order flows over contested physical warehouse stock, partial & full shipments, hardened async CSV bulk restock uploads, queued private PDF invoicing, and role-scoped operational administration.

The engineering architecture optimizes for five core invariants:

1. **Financial Immutability ([ADR-001](./adr/ADR-001-integer-minor-units-and-immutable-snapshots.md)):** Integer minor units (`BIGINT`), integer basis points (`INTEGER`), half-up `intdiv()` math, and immutable line-item & VAT snapshots.
2. **Concurrency & Deadlock Safety ([ADR-003](./adr/ADR-003-stock-reservation-ledger-and-deadlock-safe-locking.md), [ADR-004](./adr/ADR-004-idempotent-order-submission.md)):** Two-tier stock reservation ledger (`active` temporary holds vs `committed` allocations), canonical lock ordering (`companies` → `quotes` → `orders` → `invoices` → `products ORDER BY id FOR NO KEY UPDATE`), and Redis + PostgreSQL `Idempotency-Key` protection.
3. **Strict Multi-Tenant Governance ([ADR-005](./adr/ADR-005-backed-enum-state-machines-and-audit-trail.md), [ADR-010](./adr/ADR-010-credit-limit-exposure-and-opt-in-auto-approval.md)):** Database-enforced role/tenant exclusivity, Policy + Query scoping (`404` on cross-tenant IDs), backed-enum state machines, and transactional append-only `audit_logs`.
4. **Operational Simplicity on Shared KVM Infrastructure ([ADR-009](./adr/ADR-009-unified-inertia-vue-spa-without-ssr.md), [ADR-011](./adr/ADR-011-shared-kvm-deployment-and-ci-cd.md), [ADR-012](./adr/ADR-012-runtime-split-lerd-kvm-and-e2e-compose.md)):** Single FrankenPHP 8.5 production image (zero Node/SSR runtime overhead), Caddy Cloudflare Full (strict) TLS proxy on an app-specific `PUBLIC_PORT`, internal-only PostgreSQL 17 and Redis 8.12, bounded container memory limits co-hosted alongside `green-veil-cosmetic-shop`, and pre-deploy PostgreSQL + private storage backups.
5. **Decoupled Black-Box QA ([ADR-008](./adr/ADR-008-guarded-testing-control-api.md), [ADR-013](./adr/ADR-013-portfolio-demo-mode-isolation.md)):** A planned Playwright repository (`meridian-portal-e2e`, specs not written yet) will drive a dedicated `compose.testing.yml` stack via `/api/testing/*` (strictly absent in `APP_ENV=production`), while live KVM hosting exposes an isolated Portfolio Demo Mode (`APP_DEMO_MODE=true`).

---

## 2. System Context & Topology

The system runs in three separate environments. The end-to-end test repository in the diagram is planned; its test API and Compose stack already exist here:

```mermaid
flowchart TB
    subgraph External["External Clients & QA"]
        Users["B2B Users / Portfolio Visitors<br/>(Buyer, Vendor Manager, Finance Admin)"]
        CF["Cloudflare Edge<br/>(DNS + Full Strict TLS + Origin Rule)"]
        E2E["meridian-portal-e2e (planned)<br/>Playwright tests"]
    end

    subgraph KVM["Shared Linux KVM Server (/var/www/meridian-portal)"]
        Proxy["proxy (Caddy 2.10)<br/>PUBLIC_PORT:8443 -> Origin Cert"]
        App["app (FrankenPHP 8.5)<br/>Laravel 13 + Inertia v3 + Vue 3<br/>:8080 internal"]
        Worker["worker (Laravel Horizon)<br/>Queues: invoices, default,<br/>notifications, imports"]
        Sched["scheduler (schedule:work)<br/>Expiry, Overdue, Horizon, Demo Reset"]
        PG[("postgres:17-alpine<br/>ACID, Sequences, Locks<br/>Internal network only")]
        Redis[("redis:8.12-alpine<br/>requirepass + AOF<br/>Queues, Locks, Cache, Sessions")]
        Vol[("Docker Volume: storage<br/>storage/app/private/invoices<br/>storage/app/private/bulk-imports")]
    end

    Users -->|"HTTPS :443"| CF
    CF -->|"HTTPS :PUBLIC_PORT (Origin Cert)"| Proxy
    Proxy -->|"HTTP :8080 (X-Real-IP)"| App
    App --> PG
    App --> Redis
    App --> Vol
    Worker --> PG
    Worker --> Redis
    Worker --> Vol
    Sched --> PG
    Sched --> Redis

    E2E -.->|"CI/Local via compose.testing.yml<br/>HTTP :8080 + X-Testing-Secret"| App
```

### Multi-App Co-Hosting Boundary on the KVM

| Concern | `green-veil-cosmetic-shop` | `meridian-portal` | Isolation Mechanism |
|---|---|---|---|
| Install Path | `/var/www/green-veil-cosmetic-shop` | `/var/www/meridian-portal` | Separate checkouts & `.env` files |
| Compose Project | `name: green-veil-cosmetic-shop` | `name: meridian-portal` | Distinct volume & container prefixes |
| Public Host Port | Assigned `PUBLIC_PORT` (e.g., `8443` / custom) | Distinct `PUBLIC_PORT` (e.g., `8444` / custom) | Dedicated Cloudflare Origin Rule per hostname |
| Bridge Network | `green-veil-cosmetic-shop_app-network` | `meridian-portal_app-network` | Private Docker bridge; DB/Redis never exposed to host |
| Database | MySQL 8.4 | PostgreSQL 17 | Independent named volumes (`postgres_data`) |
| Cache / Queue | Redis 8.12 + `queue:work` | Redis 8.12 + Horizon | Independent `redis_data` volume & `requirepass` |
| SSR Container | Yes (`node bootstrap/ssr/ssr.js`) | **No** (ADR-009) | Saves KVM RAM; no Node in runtime image |

---

## 3. Tech Stack & Package Baseline

| Layer | Package / Runtime | Version | Rationale |
|---|---|---|---|
| **PHP Runtime** | PHP (`declare(strict_types=1)`) | `^8.5` | Readonly classes, typed constants, asymmetric visibility, FrankenPHP Alpine image. |
| **Framework** | `laravel/framework` | `^13.17` | Native PHP attributes (`#[Queue]`, `#[Tries]`, `#[Backoff]`), `/up` healthcheck, `Bus::batch`, streamlined `bootstrap/app.php`. |
| **Frontend Bridge** | `inertiajs/inertia-laravel` + `@inertiajs/vue3` + `@inertiajs/vite` | `^3.0` / `^3.11` | Unified SPA across all 3 roles using Laravel session auth + CSRF; zero OAuth/JWT boilerplate; no SSR needed ([ADR-009](./adr/ADR-009-unified-inertia-vue-spa-without-ssr.md)). |
| **UI Framework** | `vue` + `typescript` + `tailwindcss` + `@tailwindcss/vite` + `@lucide/vue` | Vue `^3.5`, TS `^5.9` (pinned; do not take 7.x), TW `^4.3` | Typed Vue SFCs (`vue-tsc`), utility styling, consistent icons, deterministic Playwright selectors. |
| **Route Typing & Build** | `laravel/wayfinder` + `@laravel/vite-plugin-wayfinder` + `vite-plus` (`vp`) | Wayfinder `^0.1`, Vite+ `^1.8` | Auto-generated TypeScript controller/route helpers (`vp build`, `vp dev`, `vp check`, `vp test`), aligned with `green-veil-cosmetic-shop`. `package.json` must alias **and** override `vite` to the `@voidzero-dev/vite-plus-core` release matching the pinned `vite-plus`. |
| **Primary Database** | PostgreSQL (`postgres:17-alpine`) | `17` | Partial unique indexes (`WHERE ... IS NOT NULL`), table `CHECK` constraints, `JSONB`, `TIMESTAMPTZ`, lock-free `SEQUENCE`s, `SELECT ... FOR UPDATE`. |
| **Cache, Locks & Queues** | Redis (`redis:8.12-alpine`, `phpredis`) + `laravel/horizon` | Redis `8.12`, Horizon `^5.x` | Atomic distributed locks (`Cache::lock`), queue priority supervision, `/horizon` dashboard for `finance_admin`. |
| **Observability** | Laravel Horizon + Audit Logs + `stderr` JSON logs | Built-in | Queue/batch metrics at `/horizon` + append-only `/admin/audit-logs` for `finance_admin`; Laravel Pulse is intentionally omitted because shared-resource KVM hosts report unreliable host-level `/proc`/disk metrics and incur avoidable DB write churn ([ADR-011](./adr/ADR-011-shared-kvm-deployment-and-ci-cd.md)). |
| **PDF Rendering** | `barryvdh/laravel-dompdf` | `^3.1` | Pure PHP deterministic invoice rendering behind `InvoicePdfRenderer` interface; zero Chromium overhead ([ADR-007](./adr/ADR-007-private-queued-pdf-invoicing.md)). |
| **Backend Tests** | `pestphp/pest` + `pest-plugin-laravel` + `pest-plugin-type-coverage` | Pest `^5.3` | Fast transactional tests against PostgreSQL 17, expressive datasets, `--type-coverage --min=100`. |
| **Static Analysis & Lint** | `larastan/larastan` (Level 8) + `laravel/pint` (`strict_comparison`, `declare_strict_types`) | Larastan `^3.16`, Pint `^1.27` | Strict type safety across `app/`, `bootstrap/app.php`, `config/`, `database/`, `routes/`. |
| **Local Dev** | Lerd (`.lerd.yaml`: PHP 8.5, Node 26, `postgres17`, `redis`) | Latest | Zero-overhead native local dev at `https://meridian-portal.test` with Vite HMR and Lerd workers ([ADR-012](./adr/ADR-012-runtime-split-lerd-kvm-and-e2e-compose.md)). |
| **Production Runtime** | `serversideup/php:8.5-frankenphp-alpine` + `caddy:2.10-alpine` | Latest | Immutable GHCR image, Caddy Cloudflare Origin TLS proxy, `deploy.sh` + `remote-deploy.sh` ([ADR-011](./adr/ADR-011-shared-kvm-deployment-and-ci-cd.md)). |

---

## 4. Application Layering & Engineering Rules

All backend code enforces strict unidirectional dependency flow:

```text
HTTP Request (Browser / Inertia / JSON / Testing Client)
   │
   ▼
Middleware (auth, role, EnsureIdempotency, EnsureTestingSecret, HandleInertiaRequests)
   │
   ▼
FormRequest (Validation, input normalization, policy authorization via authorize())
   │
   ▼
Controller (Thin coordinator: FormRequest -> readonly DTO -> Action -> Inertia / Redirect / JSON)
   │
   ▼
Action Class (App\Actions\*: single business transaction, canonical locks, state transitions,
              AuditLogger, DB::afterCommit() job & notification dispatch)
   │
   ├──▶ Stateless Domain Services (PricingResolver, CreditExposureCalculator,
   │                               SequenceDocumentNumberGenerator, AuditLogger, DompdfInvoiceRenderer)
   ├──▶ Eloquent Models & Scopes (Persistence, relationships, casts() method, tenant query scopes)
   └──▶ Queued Jobs & Notifications (Dispatched strictly inside DB::afterCommit())
```

### Mandatory Engineering Rules

1. **No business logic in Controllers:** Controllers never open `DB::transaction()`, mutate `status` or `stock_on_hand`, compute totals, or call `lockForUpdate()`. Every write operation delegates to a single-responsibility `App\Actions\*` class.
2. **No HTTP types in Actions or Domain Services:** Actions accept typed models, primitives, or `readonly` DTOs (`App\Data\*`) and return Models/DTOs—never `Illuminate\Http\Request`. This allows identical execution from Controllers, Artisan commands, Queued Jobs, Demo Seeders, and `/api/testing/*`.
3. **Zero financial math in Eloquent accessors or Vue templates:** All pricing runs through `PricingResolver`, all exposure through `CreditExposureCalculator`, and all totals use integer half-up `intdiv()` math.
4. **Canonical Lock Hierarchy (Zero Deadlocks):** Whenever a transaction acquires multiple row locks, it **must** acquire them in this strict global order:
   1. `companies` (`WHERE id = ? FOR UPDATE`)
   2. `quotes` (`WHERE id = ? FOR UPDATE`)
   3. `orders` (`WHERE id = ? FOR UPDATE`)
   4. `invoices` (`WHERE id = ? FOR UPDATE`)
   5. `products` (`WHERE id IN (...) ORDER BY id ASC FOR NO KEY UPDATE`)

   Status and expiry checks always run **after** the lock is acquired, against a freshly read row and clock.
5. **Always dispatch Jobs and Notifications inside `DB::afterCommit()`:** Prevents Horizon workers from waking up before PostgreSQL commits the triggering row (eliminates `ModelNotFoundException` race conditions).
6. **Defense-in-Depth Tenant Scoping:**
   - Every list/index query applies an explicit tenant scope (`forCompany($user->company_id)` or `forVendor($user->vendor_id)`).
   - Every single-resource route authorizes via a Laravel Policy returning `Response::denyAsNotFound()` (`404`) for cross-tenant records and `Response::deny()` (`403`) for intra-tenant role mismatches.
7. **Strict Typing Everywhere:** Every PHP file starts with `declare(strict_types=1);`, all parameters/returns/properties are typed (`pest --type-coverage --min=100`), Larastan passes at **Level 8**, and every Vue/TS file passes `vue-tsc --noEmit` and `vp check`.

---

## 5. Horizon Queue Topology & Scheduled Jobs

### Horizon Queue Priority (`config/horizon.php`)

To keep production KVM memory within the `worker` container's `448m` ceiling while preventing bulk CSV uploads from starving high-priority invoices, Horizon runs one supervisor (`balance: false`, 2 processes, `sleep: 1`) whose workers all check the queues in this order. Auto-balancing would give each queue its own worker and ignore the order. The supervisor `timeout` (130s) is longer than any job's and shorter than `retry_after` (150s), so a job never runs twice at once:

```text
Priority order: invoices > default > notifications > imports
```

| Queue | Workload | Retry / Timeout | Memory & Concurrency Policy |
|---|---|---|---|
| `invoices` | `GenerateInvoicePdfJob` | `tries=3`, backoff `[10, 30, 60]`, `timeout=60s` | Highest priority so buyers receive PDF invoices within 1–2 seconds even during a 5,000-row CSV import. |
| `default` | General async jobs & batch callbacks (`FinalizeBulkImportJob`) | `tries=3`, `timeout=60s` | Standard priority. |
| `notifications` | Queued in-app `database` Notifications | `tries=3`, backoff `[15, 60, 180]`, `timeout=30s` | Decouples multi-recipient notification fan-out from core transactions; zero SMTP/mail server needed. |
| `imports` | `ProcessBulkImportChunkJob` (200-row `Bus::batch` chunks) | `tries=3`, backoff `[10, 30]`, `timeout=120s` | Lowest priority; processed cleanly without starving checkout or invoicing. |

### Scheduled Tasks (`routes/console.php`)

Executed by the `scheduler` container (`php artisan schedule:work` in production, Lerd `schedule` worker locally):

| Cadence | Command | Condition | Behavior |
|---|---|---|---|
| Every minute | `reservations:expire` | Always | Atomically expires `active` reservations with `expires_at <= now()`, transitions parent `pending_confirmation` orders to `expired`, writes system `audit_logs` (`withoutOverlapping()`). |
| Every minute | `quotes:expire` | Always | Transitions `approved` quotes with `expires_at <= now()` to `expired` and writes system `audit_logs` (`withoutOverlapping()`). |
| Every 15 minutes | `invoices:retry-generation` | Always | Re-dispatches `GenerateInvoicePdfJob` for invoices still `generating` 15 minutes after creation (`withoutOverlapping()`). |
| Every 5 minutes | `horizon:snapshot` | Always | Captures Horizon throughput & wait-time metrics for `/horizon`. |
| Daily at `01:00` UTC | `invoices:mark-overdue` | Always | Marks `issued` invoices where `due_at < now()` as `overdue`, logs audit entry, dispatches `InvoiceOverdueNotification`. |
| Daily at `02:00` UTC | `idempotency:prune` | Always | Deletes `idempotency_keys` rows where `expires_at <= now()`. |
| Daily at `02:30` UTC | `queue:prune-batches --hours=72 --unfinished=72` & `queue:prune-failed --hours=336` | Always | Bounds PostgreSQL `job_batches` and `failed_jobs` table growth. |
| Daily at `DEMO_RESET_AT` (`03:30` UTC) | `app:demo-reset` | `APP_DEMO_MODE=true && DEMO_RESET_ENABLED=true` | Truncates domain tables, clears private demo files, re-runs `BasePortalSeeder` + `DemoPortalSeeder`, and pre-renders seeded invoice PDFs. |

---

## 6. Repository Directory Structure

```text
app/
├── Actions/          One class per write operation, grouped by area (Orders, Quotes, Inventory, ...)
├── Console/Commands/ Scheduled work and the demo reset
├── Contracts/        Interfaces for the PDF renderer and document numbers
├── Data/             Readonly DTOs passed to actions
├── Enums/            Statuses with their allowed transitions, roles, pricing sources
├── Http/             Thin controllers, form requests, middleware
├── Jobs/             PDF generation and CSV import chunks
├── Notifications/    In-app notifications
├── Policies/         Who may see and change each record
└── Services/         Pricing, credit exposure, CSV parsing, audit log
config/meridian.php   Hold times, CSV limits, demo settings
database/seeders/     Base data, demo data, end-to-end test scenarios
docker/               Caddy, container startup scripts, server-side deploy script
resources/js/         Inertia pages, components, composables and types (Vue 3 + TypeScript)
resources/views/pdf/  Invoice layout
routes/testing.php    Test control API, loaded only when APP_ENV=testing
tests/                Architecture, Concurrency, Feature and Unit
```

---

## 7. Observability & Operational Gates

| Tool / Endpoint | Access Policy | Purpose |
|---|---|---|
| `GET /up` | Public | Laravel 13 healthcheck verified by Docker `HEALTHCHECK`, `remote-deploy.sh` local HTTPS smoke test, and CI post-deploy external check. |
| `GET /horizon` | `finance_admin` only (`Horizon::auth()`) | Queue throughput, `imports` batch latency, `invoices` job latency, failed job inspection & retry. |
| `GET /admin/audit-logs` | `finance_admin` only | Filterable append-only audit trail across all quotes, orders, shipments, invoices, stock adjustments, and tenant changes. |
| Container Logs (`stderr`) | SSH / `./deploy.sh logs` | `LOG_CHANNEL=stack`, `LOG_STACK=stderr`, `json-file` driver capped at `10m x 3` per container to prevent KVM disk exhaustion. |

> **Why Laravel Pulse is omitted:** The deployment target is a shared-resource KVM host shared with other users and co-hosted apps. Pulse's `Servers` recorder (`pulse:check`) reflects shared host CPU/RAM/disk rather than accurate isolated per-app telemetry, and Pulse's continuous PostgreSQL ingestion tables add avoidable IOPS and memory overhead ([ADR-011](./adr/ADR-011-shared-kvm-deployment-and-ci-cd.md)). Local profiling during development uses Lerd's built-in SPX profiler and query analyzer instead.

---

## 8. Architectural Decision Records Cross-Reference

All binding design choices are documented individually in [`docs/adr/`](./adr/README.md):

- **Financial & Commercial Rules:** [ADR-001](./adr/ADR-001-integer-minor-units-and-immutable-snapshots.md), [ADR-002](./adr/ADR-002-deterministic-pricing-resolution.md), [ADR-010](./adr/ADR-010-credit-limit-exposure-and-opt-in-auto-approval.md)
- **Concurrency, Reliability & State Governance:** [ADR-003](./adr/ADR-003-stock-reservation-ledger-and-deadlock-safe-locking.md), [ADR-004](./adr/ADR-004-idempotent-order-submission.md), [ADR-005](./adr/ADR-005-backed-enum-state-machines-and-audit-trail.md)
- **Async Pipelines:** [ADR-006](./adr/ADR-006-chunked-async-csv-bulk-imports.md), [ADR-007](./adr/ADR-007-private-queued-pdf-invoicing.md)
- **Frontend, QA & Operations:** [ADR-008](./adr/ADR-008-guarded-testing-control-api.md), [ADR-009](./adr/ADR-009-unified-inertia-vue-spa-without-ssr.md), [ADR-011](./adr/ADR-011-shared-kvm-deployment-and-ci-cd.md), [ADR-012](./adr/ADR-012-runtime-split-lerd-kvm-and-e2e-compose.md), [ADR-013](./adr/ADR-013-portfolio-demo-mode-isolation.md)
