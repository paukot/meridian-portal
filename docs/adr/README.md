# Architectural Decision Records (ADRs)

This directory contains the accepted Architectural Decision Records governing **Meridian B2B** (`meridian-portal`). Each ADR captures the context, final decision, alternatives rejected, trade-offs, and how the decision is checked.

## ADR Index

| ID | Title | Status | Category |
|---|---|---|---|
| [ADR-001](./ADR-001-integer-minor-units-and-immutable-snapshots.md) | Integer Minor Units, Basis Points & Immutable Financial Snapshots | Accepted | Domain & Financial Integrity |
| [ADR-002](./ADR-002-deterministic-pricing-resolution.md) | Deterministic Pricing Resolution Pipeline | Accepted | Pricing Engine |
| [ADR-003](./ADR-003-stock-reservation-ledger-and-deadlock-safe-locking.md) | Two-Tier Stock Reservation Ledger & Deadlock-Safe Pessimistic Locking | Accepted | Concurrency & Inventory |
| [ADR-004](./ADR-004-idempotent-order-submission.md) | Idempotent Order Submission & Quote Conversion | Accepted | Reliability & API Safety |
| [ADR-005](./ADR-005-backed-enum-state-machines-and-audit-trail.md) | Backed-Enum State Machines & Transactional Audit Trail | Accepted | Domain Governance |
| [ADR-006](./ADR-006-chunked-async-csv-bulk-imports.md) | Chunked Async CSV Bulk Order Imports with B2B Hardening | Accepted | Async Processing |
| [ADR-007](./ADR-007-private-queued-pdf-invoicing.md) | Private Queued PDF Invoicing via `InvoicePdfRenderer` & DomPDF | Accepted | Billing & Security |
| [ADR-008](./ADR-008-guarded-testing-control-api.md) | Guarded Testing Control API (`/api/testing/*`) for `meridian-portal-e2e` | Accepted | QA & E2E Isolation |
| [ADR-009](./ADR-009-unified-inertia-vue-spa-without-ssr.md) | Unified Inertia v3 + Vue 3 + TypeScript SPA Without SSR | Accepted | Frontend Architecture |
| [ADR-010](./ADR-010-credit-limit-exposure-and-opt-in-auto-approval.md) | Credit Limit Exposure Tracking & Opt-In Quote Auto-Approval | Accepted | Commercial Controls |
| [ADR-011](./ADR-011-shared-kvm-deployment-and-ci-cd.md) | Shared-KVM Multi-App Deployment (FrankenPHP, Caddy, GHCR & `deploy.sh`) | Accepted | Infrastructure & CI/CD |
| [ADR-012](./ADR-012-runtime-split-lerd-kvm-and-e2e-compose.md) | Runtime Split: Lerd Local Dev, KVM Production Compose & `compose.testing.yml` | Accepted | Developer Experience |
| [ADR-013](./ADR-013-portfolio-demo-mode-isolation.md) | Public Portfolio Demo Mode Strictly Isolated From `/api/testing/*` | Accepted | Operations & Security |

## ADR Lifecycle Conventions

1. **Immutability:** Once an ADR is `Accepted`, do not silently alter it. Smaller changes are listed in its **Amended** line. If the core decision changes, mark the old record `Superseded by ADR-XXX` and add a new ADR.
2. **Enforceability:** Every ADR ends with a **Verification & Enforcement** section that names the constraints, tests or CI jobs behind it, and says so where a check does not exist yet.
