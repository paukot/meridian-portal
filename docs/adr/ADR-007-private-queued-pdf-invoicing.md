# ADR-007: Private Queued PDF Invoicing via `InvoicePdfRenderer` & DomPDF

- **Status:** Accepted
- **Date:** 2026-12-25
- **Supersedes:** None
- **Amended:** 2026-12-25 — invoice changes lock the row and re-check status; the PDF is drawn in parts of 100 lines to bound memory; a scheduled command retries invoices stuck in `generating`.

## Context

B2B invoices contain confidential customer pricing, VAT/tax IDs, and legal billing addresses. Generating PDFs synchronously inside order confirmation slows checkout and holds database locks longer than necessary, while storing PDFs inside `public/storage` exposes confidential commercial records to unauthenticated URL enumeration.

## Decision

1. **Contract-first abstraction:** Define `App\Contracts\InvoicePdfRenderer` (`render(Invoice $invoice): string` returning raw PDF bytes) bound in `AppServiceProvider` to `App\Services\DompdfInvoiceRenderer` (`barryvdh/laravel-dompdf`).
2. **Asynchronous generation on a dedicated queue:**
   - Inside the order confirmation transaction (`ConfirmOrderAction` or `ConvertQuoteToOrderAction`), `IssueInvoiceForOrderAction::createPending($order)` allocates a lock-free sequence number (`INV-YYYY-XXXXXX`), creates the `invoices` record with `status = generating`, snapshots `currency`, `tax_rate_bps`, `subtotal_cents`, `tax_cents`, `total_cents`, and schedules `GenerateInvoicePdfJob` inside `DB::afterCommit()`.
   - `GenerateInvoicePdfJob` uses Laravel 13 PHP Attributes: `#[Queue('invoices')]`, `#[Tries(3)]`, `#[Backoff([10, 30, 60])]`, `#[Timeout(60)]`.
   - The job renders `resources/views/pdf/invoice.blade.php` (clean HTML/CSS tabular layout optimized for DomPDF), writes bytes to the private `local` disk at `invoices/{vendor_id}/{invoice_number}.pdf` (`storage/app/private/invoices/...`), then locks the invoice row, re-checks that it is still `generating` (otherwise discards the file), sets `pdf_path`, `status = issued`, `issued_at = now()`, `due_at = now()->addDays($vendor->default_payment_terms_days)`, logs an audit entry, and dispatches `InvoiceIssuedNotification`.
   - If all attempts fail or the job is lost, the invoice stays `generating`. `invoices:retry-generation` runs every 15 minutes and dispatches the job again for invoices older than 15 minutes. The job is safe to run twice, so no extra status is needed.
3. **Policy-gated streaming download:**
   - `GET /invoices/{invoice}/download` enforces `InvoicePolicy::download` (owning buyer company, issuing vendor manager, or `finance_admin`; cross-tenant requests receive `404`).
   - Returns `409 Conflict` if `status === generating` or `pdf_path === null`.
   - Streams bytes from the private `local` disk with `Content-Type: application/pdf` and `Content-Disposition: attachment; filename="INV-YYYY-XXXXXX.pdf"`.
4. **KVM Backup Alignment:** Because invoices live in `storage/app/private` (not `storage/app/public`), `docker/remote-deploy.sh` and `backup.sh` explicitly archive `storage/app/private` inside the Docker `storage` volume on every pre-deploy and scheduled backup.

## Alternatives Considered

- **`spatie/laravel-pdf` (Browsershot / Headless Chromium):** Richer CSS (Flexbox/Grid), but bloats the production Docker image by 400+ MB and consumes heavy RAM per render on a shared KVM server co-hosted with `green-veil-cosmetic-shop`. Abstracting behind `InvoicePdfRenderer` preserves a 1-class swap path if ever needed.
- **Object storage (S3 / RustFS):** Unnecessary extra container and credential management on a single-KVM Docker Compose deployment when a named Docker `storage` volume backed up by `remote-deploy.sh` provides full persistence and simplicity.

## Consequences

- **Positive:** Fast checkout response times; zero Chromium RAM/image overhead on the shared KVM; zero public URL leakage; cleanly swappable renderer.
- **Negative / Trade-off:** `resources/views/pdf/invoice.blade.php` must use DomPDF-compatible CSS (tables, inline/block layout, DejaVu Sans font for UTF-8 currency/Polish/EU diacritics) rather than modern CSS Grid.

## Verification & Enforcement

- Pest feature tests verify: job dispatched only after commit, valid `%PDF-` binary written to private disk, `409` while generating, `200` streaming download for authorized actors, and `404` for cross-tenant buyers/vendors.
- End-to-end browser tests are planned in a separate repository (`meridian-portal-e2e`) and not written yet: they will download the PDF and check its numbers, tax IDs and totals.
