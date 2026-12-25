# ADR-005: Backed-Enum State Machines & Transactional Audit Trail

- **Status:** Accepted
- **Date:** 2026-12-25
- **Supersedes:** None

## Context

Wholesale workflows involve strict financial and legal state transitions across quotes, orders, stock reservations, invoices, and bulk imports. Allowing arbitrary `$model->update(['status' => ...])` calls across controllers invites illegal transitions (e.g., converting a `rejected` quote, cancelling a `fulfilled` order, or marking a `void` invoice `paid`) and leaves no auditable record for finance reviews.

## Decision

1. **Model every lifecycle status as a PHP 8.5 backed string enum** under `App\Enums\*` using `TitleCase` keys:
   - `QuoteStatus` (`Draft`, `Submitted`, `Approved`, `Rejected`, `Converted`, `Expired`)
   - `OrderStatus` (`PendingConfirmation`, `Confirmed`, `PartiallyFulfilled`, `Fulfilled`, `Cancelled`, `Expired`)
   - `ReservationStatus` (`Active`, `Committed`, `Consumed`, `Released`, `Expired`)
   - `InvoiceStatus` (`Generating`, `Issued`, `Overdue`, `Paid`, `Void`)
   - `BulkImportStatus` (`Pending`, `Processing`, `Completed`, `CompletedWithWarnings`, `Failed`)
   - `BulkImportRowStatus` (`Valid`, `Invalid`)
   - `UserRole` (`Buyer`, `VendorManager`, `FinanceAdmin`)
   - `PricingSource` (`PriceList`, `VolumeTier`, `Base`)
2. **Encode transition matrices directly on lifecycle enums** via three methods:
   - `allowedTransitions(): array`
   - `canTransitionTo(self $next): bool`
   - `assertTransitionTo(self $next): void` — throws `App\Exceptions\InvalidStateTransitionException`, rendered as HTTP `409 Conflict` (JSON) or Inertia validation/flash error.
3. **Require all state mutations to execute inside Action classes** (`App\Actions\*`), never inline in controllers or models.
4. **Write an append-only `audit_logs` record inside the same database transaction** via `App\Services\AuditLogger::record(...)` for every lifecycle transition and sensitive operational mutation (quote lifecycle, order lifecycle, shipment creation, invoice issuance/payment/void, stock adjustments, price list changes, user/tenant admin actions).
   - `audit_logs` has **no `updated_at`** column and no model update/delete paths.
   - `actor_id` is nullable (`NULL` for system scheduler/queue jobs such as `reservations:expire`, `quotes:expire`, `invoices:mark-overdue`, `GenerateInvoicePdfJob`).

## Alternatives Considered

- **Third-party state machine packages (e.g., `spatie/laravel-model-states`):** Adds extra class-per-state boilerplate and runtime magic that adds friction to Larastan Level 8 analysis. Pure PHP 8.5 backed enums with exhaustive `match` expressions are zero-dependency, 100% statically analyzed, and trivial to test exhaustively.
- **Eloquent model observers for auditing:** Observers fire inconsistently on bulk updates and lack rich domain context (`event` name, `metadata` such as rejection/void reason or shipment number). Explicit `AuditLogger` calls inside Actions guarantee exact business semantics inside the transaction.

## Consequences

- **Positive:** Exhaustive compile-time/static-analysis safety via Larastan Level 8; every state transition is atomic with its audit log; zero third-party state-machine overhead.
- **Negative / Trade-off:** Developers must always invoke the corresponding Action class instead of mutating `status` directly (a convention checked in code review; no automated rule prevents it).

## Verification & Enforcement

- Pest unit tests exhaustively assert every `(from, to)` pair in every enum's transition matrix (all allowed pairs succeed; every disallowed pair throws `InvalidStateTransitionException`).
- Pest feature tests verify illegal HTTP transition attempts return `409` and verify every successful Action persists the expected `audit_logs` row with accurate `actor_id`, `event`, `old_values`, and `new_values`.
