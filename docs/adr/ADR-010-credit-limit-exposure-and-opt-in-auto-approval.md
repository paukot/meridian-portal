# ADR-010: Credit Limit Exposure Tracking & Opt-In Quote Auto-Approval

- **Status:** Accepted
- **Date:** 2026-12-25
- **Supersedes:** None
- **Amended:** 2026-12-25 — one currency per company; auto-approval counts outstanding approved quotes; `orders` and `invoices` added to the lock order; direct orders also count auto-approved quotes; auto-approval requires current prices.

## Context

In wholesale B2B commerce, buyers pay on net terms (`default_payment_terms_days`, e.g., Net 30) rather than by credit card at checkout. Vendors extend a credit limit (`companies.credit_limit_cents`) to limit unpaid exposure. Two tensions arise if credit limits are implemented naively:

1. **Double-counting exposure:** Counting both `confirmed` orders and their corresponding unpaid `invoices` inflates a company's exposure by 2x.
2. **Unexpected auto-approval:** Automatically approving *every* quote below a company's credit limit bypasses vendor price/availability review even when the vendor wants manual sign-off (and breaks quote-review workflows unless explicitly opted in).

## Decision

Centralize credit exposure calculations in `App\Services\CreditExposureCalculator` with exact, non-overlapping accounting and opt-in quote auto-approval:

### 1. Credit Limit Semantics (`companies`)
- `companies.currency` is the currency of the limit and of all exposure. A company may only trade with vendors using that currency, so amounts are never summed across currencies. It cannot change once a quote or order exists.
- `credit_limit_cents = 0` means **unlimited credit** (no cap enforced; exposure is still displayed for financial visibility).
- `credit_limit_cents > 0` activates credit controls for that buyer company.
- `auto_approve_within_credit` (`BOOLEAN`, default `false`) explicitly opts a company into automatic quote approval when a submitted quote fits within available credit.

### 2. Exact Exposure Formula (Zero Double-Counting)
For a given `Company`:

```text
open_unbilled_orders_cents = SUM(orders.total_cents WHERE company_id = ? AND status = 'pending_confirmation')
open_unpaid_invoices_cents = SUM(invoices.total_cents WHERE company_id = ? AND status IN ('generating', 'issued', 'overdue'))
credit_exposure_cents      = open_unbilled_orders_cents + open_unpaid_invoices_cents
available_credit_cents     = max(0, credit_limit_cents - credit_exposure_cents)   // when credit_limit_cents > 0
```

Because `confirmed`, `partially_fulfilled`, and `fulfilled` orders always have a 1:1 `invoices` row created in the exact same confirmation transaction, summing `pending_confirmation` orders plus non-paid/non-void invoices covers 100% of active financial exposure with zero double-counting.

### 3. Enforcement Points
1. **Quote Submission (`SubmitQuoteAction`):**
   - Acquires a `FOR UPDATE` lock on `companies` row (when `credit_limit_cents > 0` and `auto_approve_within_credit === true`) to prevent concurrent submissions from racing past the limit.
   - If `company.auto_approve_within_credit === true` AND (`credit_limit_cents === 0` OR `credit_exposure_cents + outstanding_approved_quotes_cents + quote.total_cents <= credit_limit_cents`, where `outstanding_approved_quotes_cents` sums the company's other approved, unexpired quotes), and re-pricing the draft's quantities with `LinePricer` gives the same unit prices and tax (ADR-002):
     - Transitions `draft` → `submitted` → `approved` atomically (`auto_approved = true`, `reviewed_by = NULL`, `expires_at = now()->addDays(7)`), recording both audit trail events.
   - Otherwise, including when a price or the VAT rate changed or a product is unavailable: transitions `draft` → `submitted` for `vendor_manager` manual review, with the quoted snapshot unchanged.
2. **Vendor Quote Review UI (`Quotes/Show`):**
   - Displays the buyer company's live `credit_exposure_cents`, `credit_limit_cents`, and projected post-order exposure.
   - Displays a prominent **Over Credit Limit** warning badge if `credit_limit_cents > 0 && credit_exposure_cents + quote.total_cents > credit_limit_cents`. A Vendor Manager may still consciously approve (credit exception) or reject with a reason.
3. **Direct Order Placement (`PlaceDirectOrderAction`):**
   - Because direct orders bypass vendor quote review, they also count `auto_approved_quotes_cents`: the company's approved, unexpired quotes with `auto_approved = true`. Otherwise an auto-approved quote and a direct order could each use the same credit. Quotes a vendor approved by hand are conscious credit exceptions and do not count.
   - If `company.credit_limit_cents > 0` and `credit_exposure_cents + auto_approved_quotes_cents + order_total_cents > company.credit_limit_cents`, **block with `CreditLimitExceededException` (HTTP `422 Unprocessable Entity`)** returning `credit_limit_cents`, `current_exposure_cents` (including those quotes), `requested_cents`, and `available_credit_cents` (prompting the buyer to submit a Quote for vendor approval instead).
   - Locks the `companies` row `FOR UPDATE` inside the transaction before `products` lock (strict lock hierarchy: `companies` → `quotes` → `orders` → `invoices` → `products` sorted ASC) to prevent both credit-limit races and deadlocks.
4. **Approved Quote Conversion (`ConvertQuoteToOrderAction`):**
   - Always honors a vendor-approved (or auto-approved) quote within its validity window without re-blocking on credit limit (the vendor already signed off on the commitment).

## Alternatives Considered

- **Hard-blocking quote submission over credit limit:** Prevents buyers from requesting vendor credit-exception approval on large seasonal restocks.
- **Per-vendor credit limits (`company_vendor_credit_limits`):** Realistic in multi-vendor marketplaces, but adds an extra pivot management screen without changing the core transactional exposure pattern. Keeping `credit_limit_cents` on `companies` is cleaner for v1 and trivially extensible per vendor later.

## Consequences

- **Positive:** Realistic B2B credit governance; exact non-double-counted exposure; race-safe direct checkout enforcement; clear UX distinction between direct checkout (credit-gated) and quotes (vendor-approvable).
- **Negative / Trade-off:** Actions that lock both `companies` and `products` must strictly follow the canonical lock hierarchy (`companies` → `quotes` → `orders` → `invoices` → `products ORDER BY id`) to guarantee zero deadlocks.

## Verification & Enforcement

- PostgreSQL `CHECK (credit_limit_cents >= 0)` on `companies`.
- Pest unit tests verify `CreditExposureCalculator` excludes `paid`, `void`, `cancelled`, and `expired` records and never double-counts confirmed orders + their invoices.
- Pest feature tests verify: opt-in auto-approval within limit, a second quote sent to manual review when earlier approved quotes already use the limit, currency mismatch rejection, manual review of drafts with outdated prices or unavailable products, manual review when over limit or opt-in disabled, `422 CreditLimitExceededException` on over-limit direct orders, auto-approved quotes counting against direct orders while vendor-approved ones do not, and successful conversion of vendor-approved over-limit quotes.
