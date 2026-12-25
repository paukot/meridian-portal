# ADR-011: Shared-KVM Multi-App Deployment (FrankenPHP, Caddy, GHCR & `deploy.sh`)

- **Status:** Accepted
- **Date:** 2026-12-25
- **Supersedes:** None
- **Amended:** 2026-12-25 — a restore is one database transaction and also clears Redis; a dump counts as valid only when it is complete.

## Context

`meridian-portal` will be hosted on the **same self-managed Linux KVM server** that already runs `green-veil-cosmetic-shop`. Operating multiple independent Laravel applications on one KVM introduces concrete constraints:

1. **Shared host port isolation:** KVM providers frequently expose only selected high ports (not 80/443), and each app must bind its own unique public proxy port behind Cloudflare.
2. **Zero cross-app DB/Redis port collisions:** PostgreSQL and Redis containers must never publish host ports (`5432` / `6379`) in production—each Compose stack uses its own private bridge network (`app-network`).
3. **Predictable memory footprint:** Co-hosting two full Docker Compose stacks requires explicit container `mem_limit` ceilings so neither app starves the other or triggers host OOM kills.
4. **Immutable, tested release artifacts:** Production should pull the exact Docker image built and verified by CI (`ghcr.io/<owner>/meridian-portal:<commit-sha>`), with safe local fallback (`--build`), automatic pre-deploy backups, and fast commit-SHA rollbacks.
5. **PostgreSQL + Private Storage backup fidelity:** Unlike `green-veil-cosmetic-shop` (MySQL + `storage/app/public`), Meridian B2B stores data in **PostgreSQL 17** and critical legal/upload files (PDF invoices, CSV imports) in **`storage/app/private`**.

## Decision

Mirror the `green-veil-cosmetic-shop` KVM deployment pattern, tailored specifically for Meridian B2B's PostgreSQL 17 + Horizon + private-storage architecture:

1. **Runtime Container Image (`Dockerfile`):**
   - Multi-stage build rooted on `serversideup/php:8.5-frankenphp-alpine` (`base` → `vendor` → `assets` → `build` → `production`).
   - PHP extensions installed in `base`: `pdo_pgsql`, `pgsql`, `redis`, `pcntl`, `posix`, `intl`, `gd`, `zip` (supporting PostgreSQL 17, phpredis, Laravel Horizon, and DomPDF).
   - Final `production` stage removes `composer` and contains **no Node.js / npm** (ADR-009: no SSR), **no `psql`**, and **no `redis-cli`**.
   - Startup scripts in `docker/entrypoint.d/`:
     - `20-prepare-app.sh` — ensures `storage/app/private/invoices`, `storage/app/private/bulk-imports`, `storage/app/public`, `storage/framework/*`, and `storage/logs` exist inside a fresh named Docker volume.
     - `60-bootstrap-app.sh` — runs optional idempotent `php artisan app:bootstrap` after `50-laravel-automations.sh` migrations when `AUTORUN_ENABLED=true`.
2. **Production Compose Stack (`compose.yaml`, `name: meridian-portal`, deployed at `/var/www/meridian-portal`):**
   - **`app`:** FrankenPHP on internal `:8080` (`CADDY_AUTO_HTTPS=off`, `SSL_MODE=off`, `PHP_OPCACHE_ENABLE=1`, `PHP_OPCACHE_VALIDATE_TIMESTAMPS=0`, `AUTORUN_ENABLED=true`, `AUTORUN_LARAVEL_MIGRATION=true`, `AUTORUN_LARAVEL_STORAGE_LINK=true`), healthcheck `/up`, `mem_limit: 320m`.
   - **`worker`:** Same image, `command: ['php', '/var/www/html/artisan', 'horizon']`, `stop_grace_period: 150s`, healthcheck via `php artisan horizon:status`, `mem_limit: 448m`.
   - **`scheduler`:** Same image, `command: ['php', '/var/www/html/artisan', 'schedule:work']`, healthcheck `healthcheck-schedule`, `mem_limit: 256m`.
   - **`proxy`:** `caddy:2.10-alpine`, mounts `./docker/caddy/Caddyfile` + `./certs/origin.{pem,key}`, trusts **only** Cloudflare's published IP ranges (`CF-Connecting-IP`), binds `${PUBLIC_PORT:-8444}:8443` (distinct from `green-veil-cosmetic-shop`'s port; reached via Cloudflare Full (strict) Origin Certificate + Cloudflare Origin Rule), `mem_limit: 64m`.
   - **`postgres`:** `postgres:17-alpine`, internal network only (no host ports), named volume `postgres_data`, `pg_isready` healthcheck, `mem_limit: 384m`.
   - **`redis`:** `redis:8.12-alpine`, `--appendonly yes --requirepass "$$REDIS_PASSWORD"` passed via env (never visible in process list), internal network only, named volume `redis_data`, `mem_limit: 128m`.
3. **One-Command Deploy & Operations (`deploy.sh`, `docker/remote-deploy.sh`, `backup.sh`):**
   - Supports `deploy [--dry-run]`, `cert <origin.pem> <origin.key>`, `backup`, `pull-backups`, `restore <backups/FILE>`, `status`, `logs`.
   - Uses `flock` (`.deploy.lock`) on the server to prevent concurrent deploys.
   - Generates `.env` once from `.env.docker.example` with fresh `APP_KEY`, `DB_PASSWORD`, and `REDIS_PASSWORD`; never overwrites `.env` on subsequent deploys (except `PUBLIC_PORT` and `APP_IMAGE`, when passed).
   - **Pre-deploy & scheduled backups:** runs `pg_dump --format=plain --clean --if-exists --no-owner --no-privileges | gzip` (`backups/db-<stamp>-<label>.sql.gz`) and archives `storage/app/private` + `storage/app/public` (`backups/files-<stamp>-<label>.tar.gz`), verifying `gzip -t` and keeping the newest 30 (`KEEP=30`).
   - **Safe restore:** takes a `pre-restore` safety backup, stops `proxy scheduler worker app`, loads SQL via `psql --single-transaction -v ON_ERROR_STOP=1`, so a failed restore changes nothing, then clears Redis, and keeps the installed image (or extracts files tar into `storage/app`), and restarts the stack.
   - **Rollback:** `APP_TAG=<older-sha> bash docker/remote-deploy.sh deploy` (keeps current + 2 previous GHCR tags on disk).
4. **CI/CD Pipeline (`.github/workflows/ci-cd.yml` on `main`):**
   - Parallel checks: `pint`, `phpstan` (+ `pest --type-coverage --min=100`), `pest` (against real `postgres:17-alpine` + `redis:8.12-alpine`), `frontend` (`vp build` + `vp check` + `vue-tsc` + `vp test`), and `docker` (Buildx build, runtime tool-absence check, **PostgreSQL 17 smoke test** verifying migrations + `/up` + `/api/testing/reset` returning `404`, push `ghcr.io/<owner>/meridian-portal:<sha>` on `main`).
   - Post-check jobs on `main`: `deploy` (SSH `./deploy.sh deploy`, retag `:latest`, public `${DEPLOY_APP_URL}/up` curl smoke test) AND `trigger-e2e` (`repository_dispatch` `backend-updated` to `meridian-portal-e2e`).

## Alternatives Considered

- **Shared Host Reverse Proxy (single Traefik/Nginx for all apps):** Couples unrelated repositories' routing configs and TLS lifecycles on the KVM. Per-app Caddy + dedicated `PUBLIC_PORT` + Cloudflare Origin Rule keeps each app 100% self-contained and independently deployable/removable.
- **SQLite Docker smoke test (like `green-veil`):** Fails for Meridian B2B because migrations rely on PostgreSQL-specific DDL (`CREATE SEQUENCE`, partial `WHERE` indexes, `JSONB`, `TIMESTAMPTZ`, `CHECK` constraints). Running a transient `postgres:17-alpine` container during the CI `docker` job tests the exact production migration path.
- **Laravel Pulse (`laravel/pulse`, as in `green-veil`):** Deliberately omitted because the target KVM host shares CPU, memory, and disk resources with other users and co-hosted apps. Pulse's `Servers` recorder (`pulse:check`) cannot provide reliable isolated host/container resource telemetry in this environment, and its continuous ingestion into PostgreSQL (`pulse_*` tables) adds unnecessary IOPS, storage, and scheduler load. Production observability relies on Redis-backed **Laravel Horizon** (`/horizon`), append-only `/admin/audit-logs`, `/up` healthchecks, and bounded `stderr` logs.
- **Transactional SMTP / Paid Email Providers (Resend, Postmark, SES):** Deliberately omitted in v1 to keep hosting zero-cost and avoid external mail-server dependencies. All 6 domain notifications run as queued Laravel `Notification` classes using strictly the **`database` channel** (surfaced in the top-bar notification bell and `/notifications` inbox with direct entity & PDF links). This also makes live multi-role Demo Mode walkthroughs immediately verifiable in the browser, while keeping future `'mail'` delivery a 1-line addition in `via()`.

## Consequences

- **Positive:** The same deployment workflow as `green-veil-cosmetic-shop`, which already runs in production; zero host port/network collisions; memory capped at 1.6 GB in total; automated pre-deploy PostgreSQL + private-file backups; single-command rollbacks.
- **Negative / Trade-off:** Requires allocating one dedicated host port + Cloudflare Origin Certificate + Cloudflare Origin Rule per hosted app, and refreshing Cloudflare's IP list in `Caddyfile` periodically.

## Verification & Enforcement

- CI `docker` job tests the exact production image against PostgreSQL 17 on every PR and push.
- `remote-deploy.sh` validates `gzip -t`, the completion line at the end of each dump, container healthchecks (`docker compose up -d --wait`), and HTTPS `https://127.0.0.1:${PUBLIC_PORT}/up` returning `200`.
- CI `deploy` job verifies external `${DEPLOY_APP_URL}/up` after retagging `:latest`.
