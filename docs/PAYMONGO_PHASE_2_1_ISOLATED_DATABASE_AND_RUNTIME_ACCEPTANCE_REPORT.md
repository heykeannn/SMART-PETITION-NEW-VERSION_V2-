# Smart Petition EVSU — PayMongo Phase 2.1 Runtime Acceptance Report

**Date:** 2026-12-09 (Asia/Manila)  
**Target:** `evsu_paymongo_test_652dc5203f`  
**Result:** Isolated database and mocked runtime acceptance passed  
**Provider acceptance:** Not performed; PayMongo was not contacted.

## Outcome

The MariaDB provisioning permission blocker was resolved using the available local administrator socket. A fresh isolated database was provisioned with separate target-scoped migration and runtime accounts. The reviewed schema-only baseline was imported, migrations 043, 044, and 046 completed, synthetic fixtures were seeded, and the Phase 2.1 adapter, repository, race, and browser acceptance checks passed.

The test application remained in synthetic mode. `PAYMONGO_TEST_API_REQUESTS_ENABLED=false`; only injected mock transports were used. No actual API credentials were used and no provider request or payment was initiated. This report supersedes the Phase 2 report's earlier statement that database and runtime acceptance remained blocked.

## Database and permissions

- Fresh isolated database: `evsu_paymongo_test_652dc5203f`.
- Migration account: `pm_mig_652dc5203f@localhost`, with `ALL PRIVILEGES` only on the target database. Its global grant is `USAGE` only; no `GRANT OPTION` was granted.
- Runtime account: `pm_rt_652dc5203f@localhost`, with only `SELECT`, `INSERT`, `UPDATE`, `DELETE`, and `EXECUTE` on the target database. Its global grant is `USAGE` only.
- `paymongo_test_enabled()` passed its database, required-table, marker, and DML-only grant checks.
- Database state after migration: schema marker 46. Migrations 043, 044, and 046 passed the guarded runner. Migration 045 was not run; its current runner remains bound to the historical demonstration environment.
- The target contains only the reviewed schema baseline and synthetic Phase 2.1 fixtures. Generated database passwords are stored in private mode-600 files under `/tmp/evsu_paymongo_test_652dc5203f/private/`; no passwords are included in this report.

The institutional database `evsu_petition_system` and historical demonstration database `evsu_phase9_3_demo_a73a36f127` were not selected, migrated, or modified.

## Test results

**PASS:** all 46 synthetic adapter assertions. PHP syntax checks passed for the adapter, confirmation page, acceptance suite, webhook and Accounting workers, and migration runner. The student payment JavaScript passed `node --check`.

**PASS:** all 34 database-backed repository assertions, including:

- Student ownership, issued assessment, PHP currency, exact outstanding centavos, and fully paid assessment rejection.
- Mocked checkout failure, reservation, duplicate reuse, browser-return non-authority, and server retrieval without ledger credit.
- Invalid signature, amount and currency rejection, transactional rollback, and webhook event conflict detection.
- Two concurrent deliveries of one signed webhook serialized to one paid result and one duplicate result, with exactly one verified ledger credit and confirmation.
- Owner-scoped confirmation and student history, Cashier ledger summary, pending status visibility, and the Accounting manual receipt race.
- Retrieved expiry cancellation without recording a paid credit.

All network callbacks in tests were injected mocks. The actual-provider HTTP kill switch remained off.

## Browser acceptance and Student Portal UI

Authenticated desktop and 390px mobile browser checks used synthetic student accounts against the new target. The checks covered the PayMongo-disabled state, GCash test confirmation modal, pending verification, verified payment and confirmation, and a fully paid assessment. The student-owned confirmation page returned successfully and displayed the test-only notice.

The existing Student Portal header, logo, profile menu, navigation, assessment table, and View Slip / View Receipt actions remained in place. Payment controls fit in the mobile viewport. **Known limitation:** at 390px width, the portal navigation clips horizontally. This was recorded without changing the existing portal layout.

All 11 screenshots are stored under `.playwright-mcp/`:

- `.playwright-mcp/paymongo_phase21_shared_desktop_disabled.png`
- `.playwright-mcp/paymongo_phase21_shared_mobile_disabled.png`
- `.playwright-mcp/paymongo_phase21_shared_desktop_modal.png`
- `.playwright-mcp/paymongo_phase21_shared_mobile_modal.png`
- `.playwright-mcp/paymongo_phase21_shared_desktop_pending.png`
- `.playwright-mcp/paymongo_phase21_shared_mobile_pending.png`
- `.playwright-mcp/paymongo_phase21_shared_desktop_verified.png`
- `.playwright-mcp/paymongo_phase21_shared_desktop_confirmation.png`
- `.playwright-mcp/paymongo_phase21_shared_mobile_confirmation.png`
- `.playwright-mcp/paymongo_phase21_shared_desktop_fully_paid.png`
- `.playwright-mcp/paymongo_phase21_shared_mobile_fully_paid.png`

## Exact Phase 2.1 files created or modified

- `.env.example` — added the default-off `PAYMONGO_TEST_API_REQUESTS_ENABLED` setting.
- `app/paymongo.php` — added the provider-request kill switch and CLI-only mock transport injection; fixed concurrent duplicate-event hash reads to use a locking read and corrected the assessment lock query during expiry reconciliation.
- `student/paymongo_payment_confirmation.php` — loaded the shared exact-centavo helper required by the confirmation view.
- `tests/test_paymongo_adapter.php` — added coverage for the default-off provider-request kill switch; suite now has 46 passing assertions.
- `tests/test_paymongo_repository_isolated.php` — added database-backed acceptance checks; mock key validation uses the private synthetic configured key.
- `tests/paymongo_phase21_webhook_worker.php` — concurrent signed webhook worker.
- `tests/paymongo_phase21_accounting_worker.php` — Accounting assessment-lock race worker.

The 11 screenshot files listed above are the browser evidence created for this acceptance run. No other application source files were changed for Phase 2.1 runtime acceptance.

## Provider acceptance still required

Runtime and mocked acceptance do not establish official PayMongo provider acceptance. A later separately authorized provider-test step still needs:

1. Private PayMongo **test-mode** credentials and webhook signing secret provisioned outside the web root; no live credentials.
2. Approved outbound HTTPS access to the configured PayMongo test API host, enabled only for that controlled test environment.
3. A reachable HTTPS webhook endpoint configured for test-mode event delivery.
4. A test-mode hosted GCash checkout and a real signed test webhook delivery, followed by replay/idempotency and exact amount/currency verification.

Until that separate provider step is authorized and completed, PayMongo remains disabled by default and official provider acceptance remains outstanding.
