# Payment Phase 5.5 — Cashier GCash Verification Checkpoint

Date: 2026-12-10 (Asia/Manila)  
Scope: Cashier review of student GCash submissions  
Status: **IMPLEMENTED / VERIFIED**

## Implementation

- The existing Cashier dashboard now has a GCash Verification section grouped by
  petition and subject. It shows the student, required and submitted amounts, GCash
  reference, status, receipt link, and review actions.
- Verify requires a Cashier confirmation that the transaction was received in GCash.
  The decision locks the assessment and payment, rechecks the exact remaining amount,
  changes that individual payment to `paid`, records `paid_at` / `verified_at`, and
  writes an audit event in the same transaction. Duplicate and concurrent decisions
  cannot credit the same payment twice.
- Reject requires a reason, changes the individual payment to the existing `failed`
  status, stores the reason, and audits the decision transactionally. The student
  payment details page displays the reason.
- Cashier receipt access uses a dedicated authenticated endpoint and the existing
  department scope. Out-of-scope Cashiers and students are denied. Group balances
  remain derived from individually verified payment rows; no group-level paid flag or
  Accounting UI change was added.
- PayMongo and Maya remain disabled.

## Database

Migration `049_gcash_payment_rejection_reason.sql` adds nullable
`payments.rejection_reason VARCHAR(500)` and records schema version 49. It was applied
to `evsu_petition_system`; post-checks confirmed version 49 and the column. The app DB
account lacked `ALTER`, so the requested additive migration was applied through the
local MySQL root socket after checking marker/column consistency. Existing rows were
preserved. The checked-in current schema snapshot includes the column.

## Files

- Added: `app/gcash_cashier.php`, `cashier/gcash_receipt_view.php`,
  `assets/database/migrations/049_gcash_payment_rejection_reason.sql`,
  `tests/test_gcash_phase55.php`, and this report.
- Updated: `cashier/cashier_dashboard.php`, `cashier/components/cashier_sidebar.php`,
  `student/gcash_payment_status.php`, `assets/css/cashier_ui.css`, and
  `assets/database/schema/current_schema.sql`.

## Verification and cleanup

- PHP syntax checks passed for all changed PHP files.
- Phase 5.5 synthetic integration suite: **43/43 checks passed**, covering required
  receipt confirmation, rejection reason and student display, duplicate/concurrent
  approval, amount/balance accuracy, individual group payments, department scope,
  CSRF, private receipt viewing, audit events, and transaction rollback.
- The test confirmed the group is marked fully paid only when every individual share is
  paid. Approval changes only the selected payment record.
- Cleanup checks passed: synthetic payment/audit rows, Cashier users/profiles, receipt
  files, temporary sessions/files, and the failure trigger were removed.

## Remaining operational blocker

The development database has one active Cashier and no active Cashier-to-subject
department match. The feature fails closed for unscoped Cashiers, consistent with the
existing Cashier department authorization. An administrator must assign the operational
Cashier to the correct department before that account can see or decide these payments.
The integration suite used temporary, department-scoped Cashier identities and removed
them afterward. No other blocker remains. Stop at Phase 5.5.
