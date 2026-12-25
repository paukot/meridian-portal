# Meridian B2B

A wholesale ordering portal. Companies buy at their own contract prices, ask vendors for quotes, order against a credit limit and restock from a CSV file. Vendors review quotes, confirm orders and ship them in parts. Finance follows invoices and a full audit log.

The interesting part is what happens when two people act at once: the last units in stock, the last of a credit limit, a double-clicked "Place order". Those cases are tested with real parallel processes against PostgreSQL.

[![CI/CD](https://github.com/paukot/meridian-portal/actions/workflows/ci-cd.yml/badge.svg?branch=main)](https://github.com/paukot/meridian-portal/actions/workflows/ci-cd.yml)
![PHP 8.5](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white)
![Laravel 13](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)
![Vue 3](https://img.shields.io/badge/Vue-3-4FC08D?logo=vuedotjs&logoColor=white)
![PostgreSQL 17](https://img.shields.io/badge/PostgreSQL-17-4169E1?logo=postgresql&logoColor=white)
![PHPStan level 8](https://img.shields.io/badge/PHPStan-level%208-2a5ea7)
![License: MIT](https://img.shields.io/badge/license-MIT-blue)

| A partly shipped order                                                     | A quote waiting for the vendor                                                       |
| -------------------------------------------------------------------------- | ------------------------------------------------------------------------------------ |
| ![Order with one partial shipment and its invoice](docs/screenshots/order.png) | ![Quote with the buyer's credit use and approve button](docs/screenshots/quote.png) |
| **Catalog with contract prices**                                           | **CSV import with row errors**                                                       |
| ![Catalog showing contract and base prices](docs/screenshots/catalog.png)  | ![CSV import with three valid and three invalid rows](docs/screenshots/import.png)   |

## Try the demo

With demo mode on, the login page has a button for each role, so no password is needed. A banner lets you switch roles at any time.

| Role                          | What to try                                                                                                      |
| ----------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| Buyer A (Acme Industrial)     | Add products to the cart and check out, turn the approved quote into an order, open the CSV import with errors   |
| Buyer B (Globex)              | See a different company: other prices, and none of Acme's quotes, orders or invoices                             |
| Vendor Manager (Apex Supply)  | Approve a quote, confirm the waiting order, ship the rest of a partly shipped one, change stock and price lists  |
| Finance Admin (Meridian)      | Mark an invoice as paid, manage companies and users, read the audit log, open the queue dashboard (Horizon)      |

The data goes back to its starting point every night at 03:30 UTC. Visitors can also reset it from the banner, once every 30 minutes. The four demo accounts can't be edited, so nobody can lock the next visitor out.

## What's inside

**Buyers**

- Catalog with the company's own price for each product and quantity, and where that price came from: contract, volume discount or base price.
- Quotes: draft, submit, get approved or rejected, turn into an order within seven days.
- Direct orders that hold stock for 30 minutes while the vendor confirms them.
- CSV restock files of up to 5,000 rows, checked in the background with live progress. Good rows become a draft quote. Bad rows can be downloaded with the reason for each.
- PDF invoices and in-app notifications.

**Vendors**

- Quote review next to the buyer's current credit use.
- Order confirmation, partial shipments and cancellation.
- Products, stock, volume discounts and contract price lists with start and end dates.

**Finance**

- Vendors, companies, users and credit limits.
- Invoices: paid, overdue and void.
- An audit log of every status change and sensitive edit, with who did it and what changed.

## How an order moves through the system

```mermaid
flowchart LR
    A[Quote] -->|vendor approves| B[Convert to order]
    C[Direct order] --> D[Stock held for 30 min]
    D -->|vendor confirms in time| E[Confirmed<br/>stock committed]
    D -->|time runs out| F[Expired<br/>stock released]
    B --> E
    E --> G[Invoice created]
    G --> H[PDF job, queued]
    E --> I[Shipments, partial or full]
    I --> J[Fulfilled]
```

Confirming the order, committing its stock and creating the invoice happen in one database transaction. The PDF and the notifications are queued only after it commits.

## Why it's built the way it is

Each larger decision has a short record with the alternatives I rejected: see [`docs/adr`](docs/adr/README.md). [Architecture and system design](docs/01-architecture-and-system-design.md) gives the overview. The main ones:

- **Stock can't be sold twice.** [`ReserveStockAction`](app/Actions/Inventory/ReserveStockAction.php) locks the ordered products in ID order, so two orders can't deadlock or both take the last units. Stock on the shelf and stock promised to orders are counted separately, and expired holds stop counting even if the cleanup job is late. ([ADR-003](docs/adr/ADR-003-stock-reservation-ledger-and-deadlock-safe-locking.md))
- **Retrying is safe.** Every order request carries an `Idempotency-Key`. [`EnsureIdempotency`](app/Http/Middleware/EnsureIdempotency.php) replays the first answer to a repeated request. Refusals aren't stored, so a buyer can try again after a restock. ([ADR-004](docs/adr/ADR-004-idempotent-order-submission.md))
- **One place decides prices.** [`PricingResolver`](app/Services/PricingResolver.php) takes the contract price first, then the best volume discount, then the base price, and returns which rule it used. The catalog, quotes, checkout and CSV imports all use it. ([ADR-002](docs/adr/ADR-002-deterministic-pricing-resolution.md))
- **Money is whole cents.** Tax and discounts are integer math with one rounding rule. Quotes, orders and invoices keep their own copy of prices, names and VAT, so later catalog edits don't change old documents. ([ADR-001](docs/adr/ADR-001-integer-minor-units-and-immutable-snapshots.md))
- **Credit is counted once.** A confirmed order counts through its invoice, never through both. Checkout locks the company row, so two orders can't use the same remaining credit. ([ADR-010](docs/adr/ADR-010-credit-limit-exposure-and-opt-in-auto-approval.md))
- **Statuses only move along allowed paths.** Each status enum, such as [`OrderStatus`](app/Enums/OrderStatus.php), lists its own legal moves, and the audit entry is written in the same transaction as the change. ([ADR-005](docs/adr/ADR-005-backed-enum-state-machines-and-audit-trail.md))
- **Other companies' records look like they don't exist.** Policies answer `404` instead of `403` across companies, so record IDs can't be probed.

## Quality gates

Every pull request and push to `main` runs these checks. `main` deploys only when all of them pass, and it deploys the exact image that was tested ([`ci-cd.yml`](.github/workflows/ci-cd.yml)).

| Check                        | What it covers                                                                                                     |
| ---------------------------- | ------------------------------------------------------------------------------------------------------------------ |
| Pest on PostgreSQL 17        | About 770 feature, unit and architecture tests, including a permission matrix and every allowed and refused status change |
| Concurrency tests            | Six races run as parallel processes: last units, lock order, credit, repeated requests, quote conversion           |
| Vitest                       | 55 front-end tests                                                                                                 |
| PHPStan level 8              | Static analysis, plus 100% type coverage                                                                           |
| Pint, `vp check`, `vue-tsc`  | Code style, lint and strict TypeScript                                                                             |
| Docker                       | Builds the production image, starts it against PostgreSQL and checks that the test-only API is absent              |

Browser tests aren't written yet. The test-only API and the [Compose stack](compose.testing.yml) they need are in place ([ADR-008](docs/adr/ADR-008-guarded-testing-control-api.md)).

## Running it locally

You need PHP 8.5 with the `pdo_pgsql` and `redis` extensions, Composer, Node 26, PostgreSQL 17 and Redis.

```bash
git clone https://github.com/paukot/meridian-portal.git
cd meridian-portal
createdb meridian_portal
createdb meridian_portal_testing   # used by the tests
cp .env.example .env               # set DB_PASSWORD, and APP_DEMO_MODE=true
composer setup                     # install, app key, migrate, build assets
php artisan app:demo-reset         # load the demo data
composer dev                       # app server, queue and Vite together
```

Then pick a role on the login page.

### Tests

```bash
composer test:pest   # Pest in parallel
npm test             # Vitest
composer ci:check    # everything except the Docker build
```

## Deployment

Production is one Docker Compose stack on a single server: FrankenPHP, Horizon, the scheduler, PostgreSQL and Redis, behind Caddy and Cloudflare. CI builds the image once and the server pulls that build. [`deploy.sh`](deploy.sh) backs up the database and private files before every deploy, and can restore a backup. [ADR-011](docs/adr/ADR-011-shared-kvm-deployment-and-ci-cd.md) explains the setup.

## License

[MIT](LICENSE)
