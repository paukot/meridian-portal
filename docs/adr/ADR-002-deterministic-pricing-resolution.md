# ADR-002: Deterministic Pricing Resolution Pipeline

- **Status:** Accepted
- **Date:** 2026-12-25
- **Supersedes:** None
- **Amended:** 2026-12-25 — auto-approval requires the draft's prices and tax to be current.

## Context

In B2B wholesale portals, a buyer requesting a SKU may qualify for a negotiated contract price list, a volume tier discount, or the vendor's standard base catalog price. If pricing rules are duplicated across catalog controllers, frontend calculators, quote builders, direct checkout actions, and CSV importers, subtle discrepancies inevitably appear between displayed prices and invoiced totals.

## Decision

Centralize all unit price resolution inside a stateless, framework-agnostic domain service `App\Services\PricingResolver` returning a `readonly` DTO `App\Data\ResolvedPriceData` (`unitPriceCents`, `pricingSource`, `appliedRuleId`, `currency`).

`PricingResolver::resolve(Company $company, Product $product, int $quantity)` enforces strict deterministic precedence:

1. **Input Guards:** Require `$quantity >= 1` and `$product->is_active === true` (throw domain exception otherwise).
2. **Priority 1 — Active Customer Price List Override (`PricingSource::PriceList`):**
   - Match `price_lists` where `vendor_id = $product->vendor_id`, `company_id = $company->id`, `is_active = true`, `valid_from <= $asOf`, and `(valid_until IS NULL OR valid_until >= $asOf)`.
   - Match `price_list_items.product_id = $product->id`.
   - Deterministic tie-breaker if multiple active lists overlap: `ORDER BY valid_from DESC, id DESC LIMIT 1`.
3. **Priority 2 — Highest Qualifying Volume Tier (`PricingSource::VolumeTier`):**
   - Only evaluated if Priority 1 has no active matching entry for this product.
   - Match `volume_tiers` where `product_id = $product->id` and `min_quantity <= $quantity`, `ORDER BY min_quantity DESC LIMIT 1`.
   - Compute discounted unit price with integer half-up rounding: `max(1, $base - intdiv(($base * $discountBps) + 5000, 10000))`.
4. **Priority 3 — Vendor Base Catalog Price (`PricingSource::Base`):**
   - Fallback to `$product->base_price_cents` with `appliedRuleId: null`.

Additionally, provide a batch method `resolveMany(Company $company, Collection $products, array $quantitiesByProductId)` that preloads active price list items and volume tiers in 2 constant queries so catalog listings and 200-row CSV chunks suffer zero N+1 queries.

### Quote Re-Pricing Rule
- Creating or editing a **`draft`** quote resolves live prices via `PricingResolver` and snapshots them onto `quote_items`.
- Submitting a `draft` quote freezes its snapshotted prices for vendor review.
- **Auto-approval** (ADR-010) has no vendor to notice an old price, so it first re-prices the draft's quantities. It approves only if the unit prices and tax are unchanged. Otherwise, or if a product is unavailable, the quote goes to vendor review with its snapshot unchanged.
- Converting an **`approved`** quote into an order **always copies the exact approved `quote_items` snapshots** without re-running `PricingResolver`—even if catalog prices changed during the quote's approval validity window.

## Alternatives Considered

- **Stacking customer price lists with volume tiers:** Uncommon in negotiated B2B contracts (contracted rates already factor in expected volume) and introduces ambiguity over whether volume discounts apply to the base price or contract price.
- **Database views / SQL functions for pricing:** Harder to unit-test exhaustively in PHP, hides `PricingSource` and `appliedRuleId` provenance metadata, and splits business logic between SQL and PHP.

## Consequences

- **Positive:** Single source of truth across Catalog UI, Quote creation/editing, Direct Checkout, and Bulk CSV conversion; transparent `pricing_source` badges in the UI; fast exhaustive testing via Pest datasets.
- **Negative / Trade-off:** Every pricing change to a buyer's view requires passing through `PricingResolver` (no inline Blade/Vue price recalculations).

## Verification & Enforcement

- Exhaustive Pest unit datasets covering: active override precedence over volume tiers, expired/future/inactive price list fallback, overlapping active price list tie-breaking, exact tier boundaries (`min_quantity - 1` vs `min_quantity`), multi-tier selection, inactive product rejection, and batch `resolveMany()` query-count assertions.
- End-to-end browser tests are planned in a separate repository (`meridian-portal-e2e`) and not written yet: `tiered_pricing` will check the price badges in the browser.
