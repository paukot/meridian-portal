# ADR-012: Runtime Split — Lerd Local Dev, KVM Production Compose & `compose.testing.yml`

- **Status:** Accepted
- **Date:** 2026-12-25
- **Supersedes:** None
- **Amended:** 2026-12-25 — local PostgreSQL 17 runs as a project-only Lerd service.

## Context

The initial draft documentation assumed local development, E2E testing, and deployment all ran via a single local `docker-compose.yml` + `Makefile`. In practice, this workspace runs locally on **Lerd** (Podman-based PHP 8.5 + PostgreSQL + Redis + systemd workers + HMR Vite at `https://meridian-portal.test`), while production runs on the **shared KVM Docker Compose** stack (`compose.yaml` + `deploy.sh`), and the separate `meridian-portal-e2e` Playwright repository needs a zero-config containerized stack to boot against in CI and locally.

Mixing local dev mounts (`volumes: .:/var/www/html`) into production `compose.yaml` introduces dangerous drift, broken permissions, and accidental exposure of dev ports on the KVM.

## Decision

Maintain a clean **three-environment runtime separation**, each optimized for its exact purpose:

| Environment | Orchestrator | Purpose | Key Characteristics |
|---|---|---|---|
| **1. Local Day-to-Day Dev** | **Lerd** (`.lerd.yaml`) | Fast coding, Vite HMR, Pest, Pint, Larastan, Xdebug/SPX | Native PHP 8.5 FPM, `https://meridian-portal.test`, `lerd-postgres17`, `lerd-redis`, Lerd Horizon/schedule/vite workers, `composer` scripts (`composer test`, `composer ci:check`). |
| **2. Production (Shared KVM)** | **`compose.yaml`** + `deploy.sh` | Live portfolio hosting on KVM | Immutable GHCR FrankenPHP image, Caddy Cloudflare TLS edge on `PUBLIC_PORT`, internal-only Postgres 17 + Redis 8.12 (`requirepass`), Horizon + scheduler, `mem_limit` caps, `storage` volume backups. |
| **3. Black-Box E2E (`meridian-portal-e2e`)** | **`compose.testing.yml`** (standalone) | Running `meridian-portal-e2e` Playwright specs locally or in GitHub Actions | Boots built `app` + `worker` (Horizon) + `scheduler` with `APP_ENV=testing`, `TESTING_SECRET`, `APP_DEMO_MODE=false`, plain HTTP `:8080`, `tmpfs` PostgreSQL 17 + ephemeral Redis 8, zero Cloudflare/TLS or Mailpit dependency. |

### Lerd `.lerd.yaml` Cleanup
Remove unused services (`mailpit`, `meilisearch`, `rustfs`, `valkey`) from `.lerd.yaml` so the local environment mirrors production precisely:
- `services`: `postgres17` (project-only `postgres:17-alpine`; the shared `lerd-postgres` is version 16 and used by other projects), `redis` (shared, version 7 locally; CI and production run 8.12)
- `workers`: `horizon`, `schedule` (plus host `vite` worker for HMR)

### No `Makefile` Duplication
Standardize developer commands in `composer.json` scripts (`composer lint`, `composer types:check`, `composer test`, `composer ci:check`) and `package.json` scripts (`npm run dev`, `npm run build`, `npm run check`, `npm run types:check`, `npm test`), matching `green-veil-cosmetic-shop` so both Lerd and GitHub Actions invoke the exact same commands.

## Alternatives Considered

- **Single `docker-compose.yml` + override files for dev, testing, and prod:** Complicates production `compose.yaml` (which `deploy.sh` runs directly on the KVM with zero `-f` flags), slows local PHP/Vite workflows compared to Lerd, and risks accidentally exposing dev ports/volumes in prod.
- **Running `meridian-portal-e2e` directly against Lerd:** Not reproducible in GitHub Actions CI where `meridian-portal-e2e` runs on `ubuntu-latest` without Lerd installed.

## Consequences

- **Positive:** Instant local iteration via Lerd; zero-risk production `compose.yaml` identical to `green-veil-cosmetic-shop`; single-command reproducible E2E stack (`docker compose -f compose.testing.yml up -d --wait`) for `meridian-portal-e2e`.
- **Negative / Trade-off:** Two Compose files (`compose.yaml` for KVM prod, `compose.testing.yml` for E2E) must stay aligned on PHP extensions, environment defaults, and Postgres/Redis versions.

## Verification & Enforcement

- End-to-end browser tests are planned in a separate repository (`meridian-portal-e2e`) and not written yet. Until then `compose.testing.yml` is started by hand, and nothing checks it in CI.
- `meridian-portal` CI `docker` job validates `Dockerfile` + production boot against Postgres 17 on every PR.
- `lerd` `diag` `site_doctor` validates local Lerd alignment during development.
