# Smart Petition EVSU — PayMongo Phase 2 Implementation Report

**Date:** 2026-12-09 (Asia/Manila)  
**Source implementation:** Prepared in the active native PHP application  
**Runtime acceptance:** **Incomplete — no isolated database was provisioned**  
**Payment/provider boundary:** PayMongo remains disabled; no provider request or payment was made.

## 1. Outcome

Phase 2 source work adds an isolated-database guard, an additive PayMongo persistence migration, a guarded migration runner, a transactional repository using the provider-neutral `payments` ledger, six authenticated payment routes, and payment-specific controls in the existing Student Payment Assessment page. A synthetic adapter suite passed 45 assertions.

This is a **source implementation result**, not database or end-to-end acceptance. No target database or runtime account was provisioned. Migration 046 was not applied, repository transactions were not exercised against MariaDB, and the browser flow was not run. PayMongo remains disabled by default and no PayMongo API was contacted.

## 2. Documentation and source review

Relevant current documentation was reviewed before implementation: the Phase 1 adapter integration report; Phase 0 database readiness audit; comprehensive payment audit; payment sandbox workflow acceptance; Phase 0.6 cleanup blocker resolution; controlled reset preparation; and the current mock executive approval flow and its implementation report. The source inspection checked the active payment ledger and assessment helpers, Accounting payment recording, student payment page, optional payment-history joins, current migration inventory, migration 045 and its guard, and the Phase 1 PayMongo adapter.

The current schema dump contains schema-version rows through 42 and no other `INSERT` tables. No institutional account or payment records were copied. Migration 045 exists in the worktree, but its only existing migration runner is pinned to the historical demonstration database and its private backup. The PayMongo migration runner therefore refuses a target already marked 45 and does not run migration 045. That approval-flow migration was not modified or applied.

## 3. Exact files created or modified

### Created in Phase 2

- [`assets/database/migrations/046_paymongo_test_checkout.sql`](../assets/database/migrations/046_paymongo_test_checkout.sql) — additive checkout, event, and confirmation tables.
- [`tools/migrate_paymongo_test.php`](../tools/migrate_paymongo_test.php) — CLI-only database and grant guard with migration preflight and application logic.
- [`student/paymongo_payment_start.php`](../student/paymongo_payment_start.php) — authenticated, CSRF-protected checkout start.
- [`student/paymongo_checkout.php`](../student/paymongo_checkout.php) — owner-scoped active checkout redirect.
- [`student/paymongo_payment_return.php`](../student/paymongo_payment_return.php) — browser return and informational reconciliation.
- [`student/paymongo_payment_status.php`](../student/paymongo_payment_status.php) — owner-scoped status retrieval.
- [`student/paymongo_webhook.php`](../student/paymongo_webhook.php) — bounded raw-body, signed webhook endpoint.
- [`student/paymongo_payment_confirmation.php`](../student/paymongo_payment_confirmation.php) — student-owned test confirmation view.
- [`assets/js/student_paymongo.js`](../assets/js/student_paymongo.js) — payment confirmation modal behavior.

### Modified or extended in Phase 2

- [`app/paymongo.php`](../app/paymongo.php) — extended the Phase 1 adapter with the isolated database guard, checkout repository, webhook transaction, and confirmation query.
- [`tests/test_paymongo_adapter.php`](../tests/test_paymongo_adapter.php) — extended the Phase 1 synthetic suite to 45 assertions.
- [`.env.example`](../.env.example) — added empty PayMongo test settings and the exact isolated database setting; PayMongo and Maya remain disabled by default.
- [`app/group_accounting.php`](../app/group_accounting.php) — blocks Accounting manual receipt entry while a PayMongo attempt is unresolved, under the assessment lock.
- [`app/group_payments.php`](../app/group_payments.php) — makes optional provider metadata joins conditional so missing test-only tables do not break payment history and Cashier read models.
- [`student/student_payment.php`](../student/student_payment.php) — adds guarded PayMongo controls, pending status, confirmation/history links, and a compact modal within the existing page.

These files were edited within an already extensively changed worktree. Pre-existing changes were preserved.

## 4. Migration 046 design and status

Migration 046 is additive and leaves the shared `payments` ledger authoritative:

1. `paymongo_checkout_sessions` stores one checkout attempt per ledger payment. It has a foreign key to `payments`, a unique local reference, unique checkout session, payment intent and provider payment identifiers, exact integer-cent amount, PHP/live-mode check, request payload/hash, state, and timestamps.
2. `paymongo_webhook_events` uses the provider event ID as its primary key, stores the raw-payload SHA-256 and processing/rejection state, and optionally links to the ledger payment.
3. `payment_confirmations` stores a unique confirmation per payment and unique confirmation reference, owner, exact PHP amount, method and timestamp, with foreign keys to the payment and student.
4. The migration inserts schema marker 46 after creating the tables.

The guarded CLI runner expects the exact disposable database name to match `DB_DATABASE` and `PAYMONGO_TEST_DATABASE`, a schema baseline at marker 42, separate DDL and runtime identities, and target-scoped grants. It checks migration objects and markers before applying 043, 044, and 046. Migration 045 is not included because its current runner and backup checks are bound to the old demonstration database; the PayMongo runner stops if marker 45 is already present. This sequencing must be reviewed against the intended fresh test schema before runtime acceptance.

**Status: migration prepared, not applied.** No schema or marker was changed.

## 5. Transactional repository and payment controls

The repository reserves a pending row in the existing `payments` ledger while locking the issued assessment. It verifies authenticated student ownership, PHP currency, the issued assessment, and the exact outstanding amount from verified ledger payments. It associates a unique local reference, stable idempotency key, request payload/hash, and PayMongo session metadata. An unresolved attempt prevents another attempt from being created.

The signed webhook path verifies the exact raw body and test-mode signature, validates the checkout/session/reference and payment/intent IDs, GCash method, PHP currency, and exact centavo amounts. Inside a database transaction, it locks the assessment, claims each provider event ID once, rechecks the assessment and remaining balance, then updates the shared ledger payment and creates the confirmation. Repeated event IDs with different payload hashes are reported as conflicts. Invalid events do not credit the ledger.

The Accounting manual receipt path checks for a pending or processing PayMongo payment while holding the same assessment lock. This is source-level race protection; concurrent database behavior remains unverified. A browser return can request server-side status retrieval and may show pending or expired, but it cannot mark a payment paid. Definitive checkout API errors can fail an attempt; unresolved results stay blocked from duplicate checkout. An expired provider session can be recorded as expired/cancelled after retrieval.

## 6. Routes and configuration

Six routes are present: start, checkout redirect, return, status, webhook, and student-owned confirmation. Student routes use the existing role/session checks; checkout creation is POST and CSRF-protected. The webhook uses the raw request body and signature header, has a one-megabyte body limit, and does not use browser authentication or CSRF.

PayMongo is enabled only when `PAYMONGO_ENABLED=true`, `APP_ENV=test`, mode is `test`, currency is `PHP`, the secret key has an `sk_test_` prefix, a webhook secret is present, the live switch is false, the exact allowlisted database is selected, the three required tables and marker 46 exist, and grants are restricted to that target with DML-only runtime access. The API host is fixed to PayMongo HTTPS. Configuration examples contain no credential values. The active `.env` and private credentials were not read, printed, or changed. Maya’s existing sandbox fallback remains disabled in `.env.example`.

## 7. Student UI and preservation

The existing maroon header, logo, profile menu, sidebar/navigation, Payment Assessment layout, and assessment table remain in place. The original table columns and View Slip / View Receipt paths are retained. Payment-specific additions include a disabled unavailable state, test-mode notice, Pay Now / Pay Remaining Balance modal with assessment and verified-balance amounts, pending-verification status, status-check link, authorized PayMongo confirmation link, and a compact transaction history below the assessment table. The modal reuses the existing payment modal styling; no global stylesheet or unrelated student page was changed for this integration.

These preservation findings are based on source inspection. **No authenticated desktop or mobile browser run occurred, so visual behavior is not runtime-accepted.** No before/after screenshots were generated. Existing historical screenshots in the worktree are not evidence for this implementation.

## 8. Tests and results

**PASS — synthetic checks performed:**

- PHP syntax checks passed for the adapter, migration runner, Accounting and payment helpers, student payment page, all six routes, and the test file.
- JavaScript syntax check passed for `student_paymongo.js`.
- `php tests/test_paymongo_adapter.php` passed **all 45 assertions**. Coverage includes exact database allowlisting and rejection, DML-only grant validation, disabled/live/non-test/non-PHP configuration rejection, cents and GCash payload, injected mocked HTTP and idempotency header, checkout URL/reference validation, student ownership and issued assessment, browser return non-authority, raw-body HMAC validity/tampering/stale timestamp rejection, and event amount/currency/method/mode validation.
- The checked-in schema baseline was inspected without displaying row contents. Its insert statements populate only `schema_versions`, through marker 42.

**BLOCKED / NOT RUN — runtime acceptance:**

- No fresh MariaDB database was created. The available local socket identity has no grants; the application identity cannot create a schema; and `MIGRATE_DB_USERNAME` is not configured. Therefore, no exact database identity was assigned.
- Migrations 043, 044, and 046 were not executed. No database records, migration markers, accounts, or payments were changed.
- No DB-backed repository, idempotency, rollback, concurrency, manual-OR race, balance, Cashier, or Accounting integration tests were run.
- No authenticated browser verification, mobile/desktop check, or screenshot capture was run.
- No PayMongo test API request, GCash checkout, provider webhook delivery, credential validation, or live payment was attempted.

Passing source and mocked tests do not establish database readiness, browser acceptance, or PayMongo provider acceptance.

## 9. Exact next steps

1. Obtain an authorized fresh disposable MariaDB target with a unique name matching `evsu_paymongo_test_<10 lowercase hex>`. Do not use `evsu_petition_system` or `evsu_phase9_3_demo_a73a36f127`.
2. Provision it from the reviewed current schema baseline using only synthetic fixtures. Create separate target-scoped DDL and DML-only runtime identities; verify their grants and selected database before any migration.
3. Review the migration 045 sequencing decision for the new target. Its existing runner is hardcoded to the old demo and private backup. Do not reuse that runner on the new database. Resolve whether the isolated current-source test schema needs 045, then align the guarded runner/migration sequence before application. Keep 046 as the PayMongo migration.
4. Apply and verify the approved migrations on the exact fresh target only. Confirm tables, constraints, indexes, foreign keys, marker values, runtime DML-only grants, and no access to protected schemas.
5. Add synthetic student, employee, petition, group, and issued assessment fixtures in the isolated environment. Run database transaction tests for ownership, outstanding balance, duplicate/concurrent webhook delivery, exactly-once ledger credit, rollback, and Accounting manual-receipt races.
6. Run authenticated desktop and mobile browser acceptance, verify the existing portal layout and payment states, and capture before/after screenshots in a designated evidence folder.
7. Only after those checks pass and a separate provider-test step is authorized, inject private test credentials outside the web root and perform isolated PayMongo test API and webhook acceptance. Keep live mode disabled.

**Phase 2 source work stops here. PayMongo remains disabled and runtime/provider acceptance remains outstanding.**
