# Payment Phase 5.4 — GCash Submission and Pending Verification Checkpoint

Date: 2026-12-09 (Asia/Manila)  
Scope: Phase 5.4 only  
Status: **IMPLEMENTED / VERIFIED**

## Resume notes

The Phase 5.2 and 5.3 checkpoint reports were reviewed. No dedicated GCash Phase 5.4
checkpoint existed. OpenCode had already implemented most of this phase, so the work
was inspected and continued in place rather than rebuilt. The existing submit endpoint,
private receipt storage/view, Pending Verification status, student-facing details, and
synthetic integration suite were retained.

## Implementation inspected

- `student/gcash_validate_payment.php` accepts a submission only after checking the
  signed, unexpired validation token and re-uploaded receipt hash, then performs OCR
  again and requires an exact reference match. It rechecks student ownership and the
  issued assessment under a row lock, recalculates the exact outstanding amount from
  verified payments, and inserts a `gcash` payment with `pending` status.
- Assessment locking, a deterministic idempotency key, the unique payment keys, and a
  pending-payment guard prevent duplicate submissions. Repeated matching submissions
  return the existing payment. The balance calculation excludes pending payments, so
  the outstanding balance does not change before verification.
- The submitted receipt is moved to `UPLOAD_DIR` outside the web root, stored with
  restricted permissions, and referenced by a relative path and SHA-256 hash. The
  authenticated receipt endpoint scopes access to the owning student. Private receipt
  responses now include a sandbox content security policy.
- `student/student_payment.php` shows `View Payment` for a pending submission. The
  status page presents the submitted amount, reference, time, receipt link, and pending
  confirmation.
- Transaction failures roll back the payment and remove a receipt already moved to
  private storage. Cashier verification and Accounting updates were not added.

## Database

Migration `assets/database/migrations/048_gcash_payment_receipt_storage.sql` adds the
nullable `receipt_path` and `receipt_sha256` columns to `payments`; the checked-in current
schema snapshot already contains them. The development database reported schema version
48 and both columns present, so no migration was applied. Pending submissions use the
existing `payments` table; no separate payment-status table was introduced.

## Files

- Existing Phase 5.4 implementation inspected: `student/gcash_validate_payment.php`,
  `student/gcash_payment_details.php`, `student/student_payment.php`,
  `student/gcash_payment_status.php`, `student/gcash_receipt_view.php`,
  `app/gcash_receipt.php`, and `assets/js/student_gcash.js`.
- Updated: `student/gcash_receipt_view.php` (sandbox response policy),
  `tests/test_gcash_phase54.php` (collision-safe temporary trigger, synthetic audit-row
  cleanup, and nonzero CLI failure exit), and this checkpoint report.

## Verification

- PHP syntax checks passed for the Phase 5.4 PHP endpoints and integration suite.
- `node --check assets/js/student_gcash.js` passed.
- `php tests/test_gcash_phase54.php` could not run: database connection failed with
  MySQL error 2002 before fixtures or mutations were created. The test harness now
  exits nonzero for this condition.
- Connection diagnosis found the app configured for host `127.0.0.1`, port `3306`,
  database `evsu_petition_system`; PDO and mysqli defaults point to
  `/opt/lampp/var/mysql/mysql.sock`. The app PDO DSN uses TCP due to the configured IP
  host. In the restricted sandbox the TCP connection failed with MySQL error 2002.
  An approved unsandboxed, read-only probe connected successfully to
  `evsu_petition_system` (MariaDB 10.11.19), confirming sandbox network isolation as the
  cause. No credentials were displayed or changed.
- `php tests/test_gcash_phase54.php`: **44/44 checks passed**. Covered matching and
  mismatched OCR references, forged/expired tokens, ownership, transactional duplicate
  reference protection, concurrent/repeated submissions, pending status, exact amount,
  private storage, authorized receipt viewing, unchanged balance, rollback, and cleanup.
- `php tests/test_gcash_phase51.php`: **17/17 checks passed**, including QR/settings
  validation and assertions that PayMongo and Maya remain disabled.
- Post-test read-only checks confirmed schema version 48, both receipt columns, zero
  rows for the synthetic references, zero Phase 5.4 test triggers, zero GCash settings
  rows, and no Phase 5.4 temporary directories.

## Data cleanup and remaining blocker

All synthetic payment rows, references, audit entries, settings, forced-failure trigger,
receipt files, and temporary test directories were removed or rolled back. Existing
records were preserved. The only change in this resume was this checkpoint update; no
implementation or migration changes were needed. Stop at Phase 5.4; no Phase 5.5 work
is included.
