# ADR-003: Two-Tier Stock Reservation Ledger & Deadlock-Safe Pessimistic Locking

- **Status:** Accepted
- **Date:** 2026-12-25
- **Supersedes:** None
- **Amended:** 2026-12-25 — `invoices` joins the lock order; expiry is checked after the product lock is held; products are locked `FOR NO KEY UPDATE`, because `FOR UPDATE` conflicts with the key-share locks that inserting quote and order lines takes in cart order; confirming an order locks its company first.

## Context

Wholesale warehouses manage finite physical inventory contested by concurrent buyers. Two flaws commonly break B2B order processing:

1. **Overselling & multi-SKU deadlocks:** Naive read-then-write checks oversell stock under concurrent requests. Locking multiple `products` rows in arbitrary cart order (`[A, B]` vs `[B, A]`) causes PostgreSQL deadlocks (`SQLSTATE 40P01`).
2. **Confirmed-order expiration mismatch:** If every order receives a 30-minute expiring stock hold—including orders that are already `confirmed` and invoiced—a slow warehouse dispatch (>30 minutes) causes the expiration sweep to release stock out from under an invoiced order, leading to overselling and broken fulfillment.

## Decision

Implement an explicit `stock_reservations` ledger paired with **two-tier reservation durability** and **canonical lock ordering**:

### 1. Physical Stock vs Reservation Ledger
- `products.stock_on_hand` always represents **physical warehouse units currently on the shelf**. It is decremented **only** when a shipment actually dispatches goods (`CreateShipmentAction`) or adjusted explicitly by a Vendor Manager (`AdjustProductStockAction`).
- `stock_reservations` tracks every unit currently claimed by open orders (`quantity`, `consumed_quantity`, `status`, `expires_at`).

### 2. Two-Tier Reservation Lifecycle (Hybrid Order Model)
- **Tier 1 — Temporary Expiring Hold (`status = 'active'`, `expires_at = NOW() + 30 min`):**
  - Created when a Buyer places a **Direct Order** (`POST /orders`), which starts in `OrderStatus::PendingConfirmation` because no Vendor Manager has reviewed it yet.
  - If the Vendor Manager confirms the order (`POST /orders/{order}/confirm`) before `expires_at`, the hold promotes atomically to `status = 'committed'` with `expires_at = NULL`.
  - If `expires_at <= NOW()` passes without confirmation, `reservations:expire` (scheduled every minute) atomically marks the reservation `expired` and transitions the unconfirmed order to `OrderStatus::Expired`, returning stock cleanly without ever affecting confirmed/invoiced orders.
- **Tier 2 — Committed Non-Expiring Allocation (`status = 'committed'`, `expires_at = NULL`):**
  - Created directly when a Buyer converts a Vendor-**Approved Quote** (`POST /quotes/{quote}/convert`)—or promoted from `active` when a Direct Order is confirmed.
  - Never expires automatically; only leaves the held pool via incremental shipment consumption (`consumed_quantity` rises as `stock_on_hand` falls; transitions to `consumed` once `consumed_quantity = quantity`) or pre-shipment order cancellation (`released`).

### 3. Availability Formula (Zero Drift Across Partial Shipments)
Inside a transaction, after locking requested products:

```sql
SELECT product_id, COALESCE(SUM(quantity - consumed_quantity), 0) AS held_qty
FROM stock_reservations
WHERE product_id IN (...)
  AND (
    status = 'committed'
    OR (status = 'active' AND expires_at > NOW())
  )
GROUP BY product_id
```

`available = product.stock_on_hand - held_qty`

- Filtering `expires_at > NOW()` on `active` holds guarantees that even if the 1-minute scheduler lags slightly, expired temporary holds never block legitimate buyers.
- Tracking `consumed_quantity` on each reservation keeps `stock_on_hand - (quantity - consumed_quantity)` invariant across partial shipments.

### 4. Deadlock-Safe Canonical Lock Ordering
Global order: `companies` → `quotes` → `orders` → `invoices` → `products` (ascending `id`). `ConfirmOrderAction` checks hold expiry only after it holds the product locks, using a freshly read clock.

Before checking availability or mutating inventory (`ReserveStockAction`, `CreateShipmentAction`, `ConfirmOrderAction`), **always sort all target `product_id` keys ascending (`ksort()`)** and lock rows via:

```php
Product::query()
    ->whereIn('id', $sortedProductIds)
    ->orderBy('id')
    ->lock('for no key update')
    ->get()
    ->keyBy('id');
```

All transactions touching `products` remain strictly short: no external HTTP calls, no PDF rendering, and no CSV I/O occur inside the lock window.

## Alternatives Considered

- **Decrementing `products.stock_on_hand` on checkout:** Requires fragile compensating increments on expiry/cancellation, loses visibility into physical shelf count vs allocated units, and breaks clean partial-shipment accounting.
- **Optimistic locking (`version` column):** Causes cascading retry failures under high contention on low-stock SKUs. Sorted pessimistic row locks serialize contention cleanly in milliseconds.
- **Redis stock counters:** Introduces split-brain drift whenever a PostgreSQL transaction rolls back after a Redis decrement. Keeping inventory authoritative in PostgreSQL ensures full ACID consistency with orders and shipments.

## Consequences

- **Positive:** Zero overselling; zero multi-SKU lock-order deadlocks; confirmed/invoiced orders can never lose their stock allocation after 30 minutes; partial shipments preserve exact physical vs allocated stock counts.
- **Negative / Trade-off:** Every write path touching inventory must obey canonical `ORDER BY id FOR NO KEY UPDATE` locking and stay brief; stock adjustments by a Vendor Manager must prevent reducing `stock_on_hand` below currently held (`active` + `committed`) units.

## Verification & Enforcement

- PostgreSQL `CHECK` constraints: `stock_on_hand >= 0`, `quantity > 0`, `consumed_quantity >= 0 AND consumed_quantity <= quantity`, and `(status = 'active' AND expires_at IS NOT NULL) OR status != 'active'`.
- Pest feature tests verify shortage rollback (zero orphaned orders/reservations), expiry release + order expiration, partial shipment stock math, cancellation release, and vendor stock adjustment floor enforcement.
- `tests/Concurrency/OrderRacesTest.php` runs real parallel processes against PostgreSQL: the same last units, the same products in opposite order, the same credit, the same idempotency key.
- End-to-end browser tests are planned in a separate repository (`meridian-portal-e2e`) and not written yet: the `low_stock_race` and `pending_order_expiry` scenarios are ready for them.
