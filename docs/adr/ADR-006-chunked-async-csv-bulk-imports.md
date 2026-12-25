# ADR-006: Chunked Async CSV Bulk Order Imports with B2B Hardening

- **Status:** Accepted
- **Date:** 2026-12-25
- **Supersedes:** None
- **Amended:** 2026-12-25 — chunk inserts are idempotent; rows of a chunk that fails all retries become `invalid`; the error CSV keeps the upload's delimiter and escapes formulas.

## Context

Procurement managers routinely restock hundreds or thousands of SKUs from ERP/Excel spreadsheets. Synchronous CSV parsing blocks PHP-FPM/FrankenPHP workers, hits execution time/memory limits, and all-or-nothing rejection forces buyers to fix and re-upload entire spreadsheets because of a single mistyped SKU. Real-world European B2B exports also frequently include UTF-8 BOM headers and semicolon (`;`) delimiters from localized Excel installations.

## Decision

Implement an asynchronous, chunked CSV import pipeline backed by **Laravel `Bus::batch()`** on the dedicated `imports` Horizon queue with full B2B input hardening:

1. **Upload & Pre-Flight Validation (`InitiateBulkImportAction`):**
   - Accept `.csv` / `.txt` up to **5 MB** and **5,000 data rows** max (configurable via `config('meridian.bulk_import_max_rows')`).
   - Store the raw upload on the private `local` disk (`storage/app/private/bulk-imports/{company_id}/{uuid}.csv`).
   - Strip UTF-8 BOM (`\xEF\xBB\xBF`) if present on line 1.
   - Auto-detect delimiter (`,` vs `;`) from the header row and validate required headers (`sku`, `quantity`; optional `notes`).
   - Stream-count non-empty data rows via `SplFileObject` (constant memory); reject empty files or files exceeding 5,000 rows with `422`.
   - Create `bulk_imports` (`status = pending`, `delimiter`, `total_rows = N`), partition row indices into **200-row chunks**, and dispatch `Bus::batch($chunkJobs)->onQueue('imports')->allowFailures()->finally(...)` inside `DB::afterCommit()`.
2. **Duplicate SKU Detection & Chunk Validation (`ProcessBulkImportChunkJob`):**
   - Each chunk streams only its assigned line slice and preloads all candidate products for the vendor in **one** `WHERE vendor_id = ? AND sku IN (...)` query (zero N+1).
   - Trim whitespace and normalize SKU comparison (`strtoupper(trim($rawSku))` matched against canonical SKU).
   - Validate per row: SKU exists for the selected vendor and `is_active === true`; quantity is a strict positive integer (`1 <= qty <= 100000`); and flag duplicate SKUs across the entire file deterministically (`"Duplicate SKU in upload (first seen on row X)"`) using an upfront first-seen row map computed during pre-flight.
   - Bulk-insert `bulk_import_rows` (`status = valid | invalid`, `error_message`) with `insertOrIgnore` and `UNIQUE (bulk_import_id, row_number)`, so queue retries cannot duplicate rows.
3. **Finalization (`FinalizeBulkImportJob`):**
   - Aggregates exact counts from `bulk_import_rows` (`valid_rows`, `failed_rows`) and transitions `bulk_imports.status` to:
     - `completed` (`valid_rows > 0 && failed_rows === 0`)
     - `completed_with_warnings` (`valid_rows > 0 && failed_rows > 0`)
     - `failed` (`valid_rows === 0`)
4. **Partial-Success Conversion & Error Export:**
   - **Single-use conversion (`POST /bulk-imports/{import}/create-quote`):** Converts all `valid` rows into a single `draft` quote via `PricingResolver`, sets `bulk_imports.resulting_quote_id`, and guards against duplicate conversion via a PostgreSQL partial unique index (`WHERE resulting_quote_id IS NOT NULL`) + HTTP `409 Conflict`.
   - **Error CSV export (`GET /bulk-imports/{import}/errors.csv`):** Streams a RFC-4180 CSV containing `row_number,sku,quantity,notes,error_message` for all `invalid` rows (authorized via `BulkImportPolicy::view`) so buyers can fix failed lines in Excel and re-import.
5. **Queue Priority Protection:** Horizon processes `invoices` and `default` ahead of `imports`, ensuring a 5,000-row CSV upload never delays PDF invoice generation.

## Alternatives Considered

- **Synchronous controller parsing:** Times out on large files, gives no progress feedback, and fails under concurrent uploads.
- **Auto-summing duplicate SKUs in CSV:** Silently hides accidental double-paste errors in procurement sheets. Flagging duplicates explicitly forces clear buyer intent.
- **Third-party Excel libraries (`maatwebsite/excel`):** Heavy memory footprint and unnecessary dependencies when standard streaming `SplFileObject` handles CSVs in constant memory.

## Consequences

- **Positive:** Constant memory usage; graceful partial-error handling; seamless European Excel compatibility; downloadable error reports; clean live-polling UX via Inertia partial reloads.
- **Negative / Trade-off:** Requires Horizon worker running in production/testing; pre-flight pass reads the file once sequentially before dispatching chunks.

## Verification & Enforcement

- PostgreSQL partial unique index `bulk_imports_resulting_quote_id_unique` enforces single-use conversion.
- Pest unit tests verify BOM stripping, semicolon auto-detection, row validation rules, and duplicate-SKU detection across chunk boundaries.
- Pest feature tests verify `Bus::batch` execution, `completed_with_warnings` aggregation, single-use `409` guard, and authorized error-CSV download.
- End-to-end browser tests are planned in a separate repository (`meridian-portal-e2e`) and not written yet: `bulk_import_ready` will cover upload, live progress, the error file and conversion to a quote.
