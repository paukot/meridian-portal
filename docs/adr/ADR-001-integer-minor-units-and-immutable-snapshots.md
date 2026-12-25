# ADR-001: Integer Minor Units, Basis Points & Immutable Financial Snapshots

- **Status:** Accepted
- **Date:** 2026-12-25
- **Supersedes:** None

## Context

B2B wholesale transactions combine multi-line volume discounts, negotiated customer price list overrides, and vendor VAT rates. Two classic failure modes corrupt accounting data in commerce systems:

1. **Binary floating-point drift:** Storing money in `FLOAT`/`DOUBLE` or performing PHP `float` arithmetic introduces rounding drift across multi-line orders and invoice tax totals.
2. **Mutable catalog references:** Joining historical `quote_items`, `order_items`, or `invoices` back to live `products.base_price_cents`, `products.name`, or `vendors.default_tax_rate_bps` retroactively alters historical commercial documents whenever a vendor updates prices, renames SKUs, or changes VAT configuration.

## Decision

1. **Store all monetary values as PostgreSQL `BIGINT` minor units** (e.g., `1250` = `$12.50` / `€12.50` / `12.50 PLN`), paired with an explicit ISO 4217 `CHAR(3)` `currency` column (`USD`, `EUR`, `PLN`).
2. **Store all percentage discounts and tax rates in integer basis points (`INTEGER`)**, where `10000` = `100.00%`, `1000` = `10.00%`, and `2300` = `23.00%`.
3. **Perform all percentage math with deterministic integer half-up rounding** using `intdiv()`—never `float` division or `round()`:
   - Discount per unit: `intdiv(($basePriceCents * $discountBps) + 5000, 10000)`
   - Order/Quote VAT: `intdiv(($subtotalCents * $taxRateBps) + 5000, 10000)`
4. **Snapshot commercial terms onto documents at creation time:**
   - **Document headers (`quotes`, `orders`, `invoices`):** snapshot `currency`, `tax_rate_bps` (from `vendors.default_tax_rate_bps`), `subtotal_cents`, `tax_cents`, and `total_cents`.
   - **Line items (`quote_items`, `order_items`):** snapshot `sku_snapshot`, `name_snapshot`, `unit_price_cents`, `pricing_source`, `applied_rule_id`, and `line_total_cents`.
5. **Single-vendor document scope with uniform vendor-level VAT:** Every quote, order, and invoice belongs to exactly one `vendor_id` and uses that vendor's currency and `default_tax_rate_bps` (snapshotted on the header).

## Alternatives Considered

- **PostgreSQL `NUMERIC(12, 2)` with `bcmath`:** Accurate in SQL, but awkward in PHP/TypeScript JSON payloads (strings everywhere, risk of accidental `float` coercion in JS/JSON serialization). Minor-unit `BIGINT` values are exact integers across PostgreSQL, PHP 8.5, JSON, and TypeScript (`number`, safe up to `2^53 - 1`, i.e., ~$90 trillion).
- **Per-product VAT overrides (`products.tax_rate_bps`):** Increases invoice grouping complexity (multi-rate VAT summary tables) without materially improving core B2B architectural value in v1. Can be added later as a nullable column overriding `vendors.default_tax_rate_bps` while keeping header/line snapshot immutability.

## Consequences

- **Positive:** Zero floating-point drift; historical quotes, orders, and PDF invoices remain immutable even after catalog edits or SKU deactivation; simple JSON serialization.
- **Negative / Trade-off:** Frontend and Blade PDF views must always format monetary integers through shared currency/percentage formatters (`formatMoney(cents, currency)` and `formatBps(bps)`), never raw division in templates.

## Verification & Enforcement

- PostgreSQL `CHECK` constraints enforce `base_price_cents > 0`, `unit_price_cents > 0`, `subtotal_cents >= 0`, `tax_cents >= 0`, `total_cents >= 0`, and `tax_rate_bps BETWEEN 0 AND 10000`.
- Pest unit datasets verify half-up rounding edge cases (exact `.5` cent boundaries, `1` cent floors, large wholesale totals).
- Pest feature test modifies a product's SKU/price and vendor's VAT rate after order creation and asserts existing quote, order, and invoice totals/snapshots remain unchanged.
