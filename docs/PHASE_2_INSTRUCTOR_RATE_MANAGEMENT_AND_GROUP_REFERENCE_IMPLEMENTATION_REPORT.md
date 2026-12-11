# Phase 2 — Super Admin instructor-rate authority and standardized petition group references

Date: 2026-12-04, Asia/Manila. Test timestamps may appear as 2026-12-03/04 UTC.

## Outcome: PASS for the scoped Phase 2 implementation

Phase 2 is implemented and verified in isolated databases:

- Super Admin is now the sole write authority for instructor hourly rates.
- Accounting is read-only for rates; every authenticated Accounting POST to the Accounting dashboard is rejected with HTTP 403.
- Every accepted rate change writes an immutable history row and an `instructor_rate_updated` audit record in the same transaction as the profile update.
- New petition groups receive `PET-YYYY-NNNN` references from a concurrency-safe annual sequence while the numeric `group_id` remains the primary identifier.
- Existing historical group references, published assessments, payments, and PAOS snapshots are preserved unchanged.
- Stale unpublished assessments must be recalculated after a rate change before they can be published.

**160 PASS, 0 FAIL across five executed suites (46 + 23 + 14 + 55 + 22 assertion lines).** This count covers the Phase 2 authority/reference suites and the available isolated PAOS/notification regressions. It is an assertion count, not a coverage percentage.

No production database write, migration, or authentication was performed. Production remains at schema marker 33 and does not contain the two new tables.

## Scope and deliberate exclusions

Implemented only Phase 2 of the [payment workflow roadmap](NEW_PAYMENT_WORKFLOW_IMPLEMENTATION_ROADMAP.md):

- instructor-rate authority, validation, history, audit, and read-only Accounting;
- standardized, concurrency-safe petition group references reusing `petition_groups.reference_no`;
- display of group references in authorized student modules;
- isolated tests and regression checks for the changed authority and reference paths.

Not implemented, and not claimed:

- Cashier pages or the Accounting/Cashier handoff;
- payment providers, mocks, PayMongo, GCash, or webhook handling;
- GPC;
- mock VPAA/President approvals or Ready for Signature;
- formula changes. The confirmed `LEC 1.15`, `LAB 1.20` multipliers are untouched.
- resolution of the institutional 6-week versus 18-week decision. Existing behavior is preserved.
- unrelated UI redesign or production deployment.

## Documentation-first analysis

Reused the verified [Phase 1.2 report](PHASE_1_2_PAOS_NOTIFICATION_FIX_AND_BASELINE_COMPLETION_REPORT.md), the [roadmap](NEW_PAYMENT_WORKFLOW_IMPLEMENTATION_ROADMAP.md), the [cashier readiness audit](PAYMENT_CASHIER_WORKFLOW_READINESS_AUDIT.md), and the [architecture audit](EVSU_FULL_SYSTEM_ARCHITECTURE_AUDIT.md). No repeat audit or codebase restart was performed.

The existing `save_instructor_rate()` validation path, `faculty_profiles.hourly_rate`, `petition_groups.reference_no`, and the current assessment/publish lifecycle were reused rather than replaced.

## Instructor-rate authority

### Service authority

[app/instructor_rates.php](../app/instructor_rates.php) now requires the acting account to be Super Admin through `workflow_actor('superadmin')`. Accounting, Department Head, faculty, students, and executive roles cannot call the service directly or through a page request.

Validation is retained and centralized:

- amounts are parsed through the existing exact money helpers; negative, over-precision, empty, and malformed values are rejected;
- explicit `0.00` remains a valid configured value and is stored as `0.00`, not `NULL`;
- an unset rate remains `NULL` and blocks assessment calculation with `Super Admin must set a positive instructor hourly rate before calculating an assessment.`;
- the rate-change reason is optional and capped at 255 characters;
- the history table must exist before a change is accepted, giving a clear migration-034 error instead of silently skipping history.

A no-op save (new value equal to the stored value) does not create a history or audit row, so unchanged submissions cannot inflate the trail.

### Transaction and history behavior

The profile update, `instructor_rate_history` insert, `lastInsertId()` capture, and audit write occur in one transaction:

- `previous_rate` is the locked prior value;
- `new_rate` is the exact accepted value;
- `actor_user_id` identifies the Super Admin;
- `reason` is stored when provided;
- the audit details include `previous_rate`, `new_rate`, `reason`, `rate_history_id`, and `"authority":"superadmin"`.

Nested transactions are supported because the service commits only when it owns the transaction. Any failure rolls back the whole rate change.

### Accounting read-only behavior

[accounting/accounting_dashboard.php](../accounting/accounting_dashboard.php) no longer contains a rate POST handler. It returns HTTP 403 for any authenticated POST to the dashboard and renders [app/accounting_instructor_rates_view.php](../app/accounting_instructor_rates_view.php) as read-only. A request without a valid CSRF token is rejected earlier with HTTP 419 by the shared bootstrap guard.

Accounting can still search and view rates, calculate assessments, and publish assessments using the saved rate. Accounting cannot change a rate through the dashboard, the service, instructor creation, or instructor editing.

### Super Admin page

New [superadmin/instructor_rates.php](../superadmin/instructor_rates.php) provides:

- instructor search by name, employee number, or department;
- current rate display, including `Not Set`;
- an edit form with validation and an optional reason;
- the 100 most recent history rows with previous/new rate, reason, actor, and timestamp.

[superadmin/components/superadmin_sidebar.php](../superadmin/components/superadmin_sidebar.php) now exposes the page as **Instructor Rates**. The existing Super Admin instructor-management page remains a summary and does not accept a rate field.

### Direct-mutation defenses

Department Head and Super Admin instructor create/edit endpoints reject any submitted `hourly_rate` field:

- `app/department_instructors.php`
- `department_head/departHead_instructors.php` (UI wording only; no rate input)
- `superadmin/management_action.php`
- `tools/create_account.php`

The dedicated rate endpoint and service are required to change a rate.

## Petition group references

### Identifier model

`petition_groups.group_id` remains the internal numeric primary identifier and foreign key target. `reference_no` remains the human-readable reference and is now generated as `PET-YYYY-NNNN` for new groups.

The design deliberately keeps group references distinct from:

- individual petition references (`EVSU-P-...`);
- payment/receipt references;
- PAOS control numbers (`EVSU-PAOS-...`).

### Concurrency-safe annual sequence

New additive table `petition_group_reference_sequences` stores one row per year. [app/petition_batches.php](../app/petition_batches.php) allocates with:

```sql
INSERT INTO petition_group_reference_sequences (ref_year, last_value) VALUES (?, 1)
ON DUPLICATE KEY UPDATE last_value = last_value + 1;
```

The row lock serializes concurrent allocation for the same year, and the sequence increment participates in the caller's transaction. A rolled-back group-creation transaction did not issue a reference, so a number is never exposed and then reused after a successful issuance. Cancelled groups keep their original reference; the next group receives a new number.

`petition_groups.reference_no` already has a unique index in the canonical schema and in the inspected production database, providing a second defense against duplicate references.

### Migration 034

New [assets/database/migrations/034_superadmin_rate_authority_and_group_references.sql](../assets/database/migrations/034_superadmin_rate_authority_and_group_references.sql):

- creates `instructor_rate_history`;
- creates `petition_group_reference_sequences`;
- seeds each annual counter from the highest existing `PET-YYYY-NNNN` reference;
- inserts schema marker 34.

It is additive and idempotent (`CREATE TABLE IF NOT EXISTS`, `INSERT ... ON DUPLICATE KEY UPDATE`, `INSERT IGNORE`). It does not alter or rewrite `petition_groups`, `petition_groups.reference_no`, rates, assessments, payments, approvals, PAOS rows, or files.

The canonical [current_schema.sql](../assets/database/schema/current_schema.sql) includes the two table definitions and schema marker 34 for isolated test-database creation. The dump does not seed the sequence counter itself, so the acceptance test applies migration 034 explicitly.

### Display and search

- [app/petitions.php](../app/petitions.php) exposes `group_reference_no` separately from the individual petition `reference_no`.
- [student/student_myPetition.php](../student/student_myPetition.php) displays `Group: PET-...` under the petition reference.
- [student/student_payment.php](../student/student_payment.php) displays the group reference on pending assessment rows.
- Existing Department Head group listing/search by reference remains intact.
- Accounting and PAOS views continue to read `petition_groups.reference_no`; no reference format assumptions were added to financial or PAOS code.

## Authorization matrix

| Operation | Super Admin | Accounting | Department Head | Other roles |
|---|---|---|---|---|
| View instructor rates | Yes | Yes, read-only | Yes, read-only | Denied |
| Change instructor rate | Yes, dedicated page/service | Denied (403) | Denied | Denied |
| Create/edit instructor with rate field | Denied through those endpoints | Denied | Denied | Denied |
| View rate-change history | Yes | Not exposed | Not exposed | Denied |
| Create petition batch / issue group reference | Yes | Denied | Denied | Denied |
| View group reference in own records | Yes | Yes where already authorized | Yes, own department | Student, own petitions only |

## Security and data-preservation properties verified

- Non-Super-Admin direct service calls throw `You are not authorized for this operation.`
- Accounting direct POST to the rate handler is denied and does not change the rate.
- Department Head direct POST and direct service calls are denied.
- Missing CSRF is rejected before rate processing.
- Invalid rates do not overwrite the stored value and do not create history rows.
- Instructor creation with a rate field is rejected and inserts no user or faculty profile.
- Published group assessments are not retroactively changed by a later rate update.
- Issued student fee assessments retain their historical amount.
- Existing PAOS snapshots and PDF/SHA-256 files remain unchanged after a rate update.
- Editing an instructor preserves the Super Admin-managed rate.
- New group references are unique and monotonic per year; historical legacy and `PET` references are preserved exactly.
- Student group references remain scoped to the authenticated student.

## Test environment and safety

| Item | Actual evidence |
|---|---|
| Source schema | `assets/database/schema/current_schema.sql` with additive migrations required by the relevant suite |
| Databases | Disposable names: `evsu_rates_test_*`, `evsu_phase2_groupref_*`, `evsu_phase11_test_254a6baa3d`; all dropped after execution |
| Rate/reference tests | Fresh isolated schema; no production data |
| PAOS regression | Isolated synthetic fixture with private `/tmp/opencode/...` uploads; no external email or payment provider |
| Database account | Local test runs used the local administrative account through `LOGIN_TEST_DB_USERNAME`; production credentials were not printed |
| Production access | Read-only metadata checks only: `SELECT DATABASE()`, `MAX(version)`, `information_schema` table presence |
| Production state after testing | Database `evsu_petition_system`; max schema version 33; both migration-034 tables absent |
| Git | No commit, reset, checkout, stash, or destructive operation; pre-existing modified and untracked user work was preserved |

## Actual executed assertion counts

| Suite | PASS | FAIL | Notes |
|---|---:|---:|---|
| `tests/test_instructor_rates.php` | 46 | 0 | Authority, validation, history, audit, read-only UI, migration-034 fail-closed behavior, stale-draft recalculation, historical snapshot preservation |
| `tests/test_department_instructors.php` | 23 | 0 | Department Head cannot submit a rate on create/edit; existing department workflow preserved |
| `tests/phase2_group_reference_acceptance.php` | 14 | 0 | Migration seeding/idempotency, format, audit, cancellation, 12-process concurrency, historical preservation, student/department visibility |
| `tests/test_paos_full_workflow_regression.php` | 55 | 0 | Existing V1–V6 PAOS workflow plus new checks that a Super Admin rate change leaves assessment, snapshots, PDFs, and hashes unchanged |
| `tests/phase12_notification_acceptance.php` | 22 | 0 | Existing final-notification acceptance after the same isolated PAOS run |
| **Total** | **160** | **0** | All executions exited successfully |

### Preservation of the verified Phase 1.2 baseline

The previously verified baseline was **169 PASS**: 52 full-workflow, 40 browser, 24 PAOS-security, 22 notification, and 31 PDF/schema assertions. That historical result is not relabeled or replaced by this Phase 2 count.

In this continuation run, the available PHP regressions were re-executed against a fresh isolated database:

- the full workflow suite now reports **55 PASS** because the original 52 checks are retained and three Phase 2 snapshot-preservation checks were added;
- notification acceptance reports **22 PASS**, matching the baseline suite;
- the browser, PAOS-security, and PDF/schema suites were not reconstructed because their pre-existing browser/task fixtures were outside this Phase 2 scope. No Phase 2 change alters the browser-only paths, PDF generation, or schema/evidence checks they exercise. Their Phase 1.2 result remains historical evidence, not a new Phase 2 claim.

No baseline assertion was deleted or weakened. Test changes were limited to the intentional authority change and the new Phase 2 assertions.

Supporting checks not counted as assertions:

- PHP syntax lint passed for every changed/new PHP application and test file.
- The two migration-034 tables were created twice in the same isolated schema without error, proving idempotency.
- The 12 concurrent workers each returned one reference; the sorted set was exactly `PET-2031-0001` through `PET-2031-0012`.
- The production metadata check confirmed schema marker 33 and absence of both new tables.

Not executed in this run:

- `tests/phase11_paos_security.php` was updated to use a Super Admin actor for the rate helper it invokes, but its pre-existing fixture/browser prerequisites were not reconstructed after the Phase 1.2 baseline. Its Phase 1.2 result remains historical, not a Phase 2 claim.
- `tests/test_multiple_petition_batches_workflow.php` depends on an existing `/tmp/evsu-multiple-batches-path` browser fixture that was not part of this isolated run. Equivalent group-reference creation, cancellation, historical preservation, and concurrency behavior is covered by `phase2_group_reference_acceptance.php`.

## Test-only changes for the intentional authority change

- [tests/test_instructor_rates.php](../tests/test_instructor_rates.php): expects Super Admin writes and Accounting/Department Head denial; adds history/audit, no-op, invalid-rate, CSRF, direct-call, stale-draft, and snapshot assertions. No assertion was weakened.
- [tests/test_department_instructors.php](../tests/test_department_instructors.php): wording changed from “Only Accounting” to “Only Super Admin” for rejected rate fields; the denial behavior still executes.
- [tests/test_paos_full_workflow_regression.php](../tests/test_paos_full_workflow_regression.php): the rate fixture now acts as Super Admin and adds snapshot/PDF preservation checks after a rate change.
- [tests/phase11_paos_security.php](../tests/phase11_paos_security.php): rate fixture actor changed to Super Admin; not re-executed in this run.
- New isolated helpers: `tests/phase2_group_reference_acceptance.php`, `tests/phase2_reference_worker.php`, `tests/phase2_prepare_paos_regression_db.php`.

## Migration and deployment notes

1. Apply migration 034 to an isolated or backed-up deployment before enabling the Super Admin rate page and batch creation in that environment.
2. Do not apply it to the current production database as part of this Phase 2 work. No production migration was performed.
3. The migration is additive. Existing `group_id` values and historical `reference_no` values remain valid.
4. If the application is rolled back before any new rate/reference data is written, the page can be disabled and the old authority restored without touching historical snapshots. If the tables are dropped after real history has been written, that history is lost; prefer disabling the page over dropping the tables.
5. Do not rewrite issued group references or published financial/PAOS records during any rollback.

## Files changed for Phase 2

Application and UI:

- `app/instructor_rates.php`
- `accounting/accounting_dashboard.php`
- `app/accounting_instructor_rates_view.php`
- `app/petition_batches.php` (existing untracked working-tree file; reference generator and creation path updated)
- `app/petitions.php` (`group_reference_no` in `student_petitions()`)
- `app/group_accounting.php` (authority wording and existing stale-rate guard text)
- `app/department_instructors.php`
- `department_head/departHead_instructors.php`
- `superadmin/management_action.php`
- `tools/create_account.php`
- `superadmin/instructor_rates.php` (new)
- `superadmin/components/superadmin_sidebar.php`
- `student/student_myPetition.php`
- `student/student_payment.php`

Database:

- `assets/database/migrations/034_superadmin_rate_authority_and_group_references.sql` (new, additive)
- `assets/database/schema/current_schema.sql` (migration-034 tables and marker 34 appended)

Tests:

- `tests/test_instructor_rates.php`
- `tests/test_department_instructors.php`
- `tests/test_paos_full_workflow_regression.php`
- `tests/phase11_paos_security.php`
- `tests/phase2_group_reference_acceptance.php` (new)
- `tests/phase2_reference_worker.php` (new)
- `tests/phase2_prepare_paos_regression_db.php` (new)

The working tree already contained substantial unrelated modified and untracked user work before Phase 2. Those files were preserved; this phase did not revert, reformat, or delete them.

## Remaining limitations

- Migration 034 is not deployed to production. The new Super Admin rate page correctly fails closed with a migration message until it is applied.
- No browser-level visual acceptance was run for the new Super Admin page in this phase; its behavior is covered by direct isolated requests and HTML assertions.
- The institutional 6-versus-18-week decision and mixed lecture/laboratory policy remain unresolved and were intentionally not changed.
- The group reference is displayed where the existing authorized modules already list petition groups; this phase did not redesign those modules.

## Final status

Phase 2 is complete for the authorized scope and passes the executed isolated tests. The verified baseline behavior for assessments, approvals, PAOS, and notifications remains intact in the executed regression suites. A continuation verification after the interrupted run re-executed the Phase 2 suites and the available isolated PAOS/notification regressions with the counts above; no new failure appeared. Production remains at schema marker 33 with both migration-034 tables absent. Work stops here; no Phase 3 Cashier or payment-provider work was started.
