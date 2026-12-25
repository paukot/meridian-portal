# ADR-009: Unified Inertia v3 + Vue 3 + TypeScript SPA Without SSR

- **Status:** Accepted
- **Date:** 2026-12-25
- **Supersedes:** None

## Context

Meridian B2B serves three distinct roles (`buyer`, `vendor_manager`, `finance_admin`) with rich interactive workflows: live catalog pricing previews, multi-line quote builders, direct checkout with idempotency keys, partial shipment drawers, async CSV import progress polling, and operational CRUD for products, price lists, volume tiers, and tenants.

We evaluated two major architectural questions:
1. Whether to split the UI into Inertia (buyers) + Filament 5 (vendor/finance admins) versus a single unified Inertia SPA.
2. Whether to run an Inertia SSR Node container in production on the shared KVM server.

## Decision

1. **Frontend Stack:** Standardize on **Inertia.js v3** (`inertiajs/inertia-laravel ^3.0`, `@inertiajs/vue3`, `@inertiajs/vite`) + **Vue 3** (`^3.5`) + **TypeScript** (`^5.9`, strict `vue-tsc`) + **Tailwind CSS v4** (`@tailwindcss/vite`) + **Lucide Vue** (`@lucide/vue`) + **Laravel Wayfinder** (`laravel/wayfinder`, `@laravel/vite-plugin-wayfinder`) + **Vite+** (`vite-plus` / `vp build`, `vp dev`, `vp check`, `vp test` with Vitest).
2. **Unified SPA for All 3 Roles:** Build all Buyer, Vendor Manager, and Finance Admin workflows inside one cohesive Inertia + Vue 3 application with role-aware navigation, shared layout chrome, shared TypeScript domain types, and deterministic `data-testid` / accessible ARIA attributes for the planned browser tests.
   - Operational queue observability remains on **Laravel Horizon** at `/horizon`, strictly gated to `finance_admin` (Laravel Pulse is omitted on the shared-resource KVM host; see [ADR-011](./ADR-011-shared-kvm-deployment-and-ci-cd.md)).
3. **No Inertia SSR (`INERTIA_SSR_ENABLED=false`):**
   - Meridian B2B is an authenticated wholesale portal behind `/login`; search-engine crawler indexing of authenticated portal pages is not needed.
   - Dropping the `ssr` Node container removes Node.js from the final production Docker image entirely (smaller image, smaller attack surface) and saves ~80–120 MB of resident RAM on the shared KVM host co-hosted with `green-veil-cosmetic-shop`.

## Alternatives Considered

- **Inertia for Buyers + Filament 5 for Vendor/Finance Admins:** Filament speeds up boilerplate tables, but splits the codebase across two UI paradigms (Vue/Tailwind + Livewire/Blade), would force browser tests to handle two completely different DOM/navigation lifecycles, and adds Livewire/Filament PHP memory & build complexity.
- **Inertia SSR container (as in `green-veil-cosmetic-shop`):** Essential for a public B2C storefront needing product-page SEO, but unnecessary overhead for a login-gated B2B procurement portal.
- **React 19 instead of Vue 3:** Viable, but Vue 3 + Vite+ + Wayfinder aligns directly with the existing `green-veil-cosmetic-shop` toolchain and CI scripts (`vp check`, `vue-tsc`, `vp test`).

## Consequences

- **Positive:** Single mental model, shared components (money/BPS formatters, status badges, audit timeline, tenant tables), generated type-safe Wayfinder routes, lean production Docker image without Node runtime, lower KVM memory usage, consistent Playwright selectors across all 3 roles.
- **Negative / Trade-off:** Vendor/Finance CRUD screens (Products, Price Lists, Volume Tiers, Vendors, Companies, Users, Audit Logs) are built as custom Vue 3 views rather than Filament resources, which took more work.

## Verification & Enforcement

- CI `frontend` job runs `npm run build` (which triggers Wayfinder generation), `npm run check` (`vp check`), `npm run types:check` (`vue-tsc --noEmit`), and `npm test` (`vp test` / Vitest).
- CI `docker` smoke test asserts the production runtime image contains neither `node` nor `npm` nor `composer`.
