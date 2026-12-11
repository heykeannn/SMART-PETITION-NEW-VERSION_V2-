# Phase 1 — Runtime Validation and End-to-End Baseline Report

**Project:** Smart Petitioned Subject Management System EVSU  
**Project path:** `/opt/lampp/htdocs/SMART-PETITION-BACKUP`  
**Validation date:** 2026-12-04, Asia/Manila  
**Scope:** Runtime validation and isolated testing foundation only. No Phase 2 feature implementation was performed.

## Executive summary

Phase 1 established a usable runtime baseline and safely executed the existing PAOS regression workflow against a disposable clone of an existing synthetic browser fixture. Apache, MariaDB, PHP 8.3.37, PDO MySQL, the local HTTP endpoint, browser automation, and private document storage are available.

The live database was accessed read-only and identified as `evsu_petition_system`, MariaDB `10.11.19-MariaDB`, with the highest recorded schema marker `33`. The marker ledger is not contiguous; versions `1, 2, 8, 10–13, 15–17, 19–27, and 29–33` are present, while versions `3–7, 9, 14, 18, and 28` have no marker. Existing migration files and application capability checks must therefore be interpreted together rather than treating `MAX(version)` as proof of a linear migration history.

The isolated workflow reached synthetic student eligibility, Department Head approval, PAOS V1, Accounting assessment publication and PAOS V2, manual payment completeness, Accounting approval and PAOS V3, and Campus Director approval and PAOS V4. It then failed at a PAOS view assertion. The immediate root cause is a precondition defect in the existing regression test harness: the actor object passed to `paos_can_view()` omits `is_active`, while the application authorization path requires it. The application and test harness were not modified.

VPAA/President completion, PAOS V5/V6 integrity assertions, authenticated browser workflow, and HTTP PAOS download were not reported as passed because the test stopped at that failure and production authentication was intentionally not used.

## Documentation-first baseline

The following Phase 0 reports were read before focused runtime work:

- [FULL_SYSTEM_ARCHITECTURE_AND_FUNCTION_AUDIT.md](./FULL_SYSTEM_ARCHITECTURE_AND_FUNCTION_AUDIT.md)
- [PAYMENT_CASHIER_WORKFLOW_READINESS_AUDIT.md](./PAYMENT_CASHIER_WORKFLOW_READINESS_AUDIT.md)
- [FULL_END_TO_END_TESTING_REPORT.md](./FULL_END_TO_END_TESTING_REPORT.md)
- [PAOS_MOCK_APPROVAL_AND_FINALIZATION_AUDIT.md](./PAOS_MOCK_APPROVAL_AND_FINALIZATION_AUDIT.md)
- [NEW_PAYMENT_WORKFLOW_IMPLEMENTATION_ROADMAP.md](./NEW_PAYMENT_WORKFLOW_IMPLEMENTATION_ROADMAP.md)

This report updates only the previously identified runtime blockers and test baseline. It does not repeat the full architecture audit.

## Runtime verification

| Check | Actual result | Classification | Evidence |
|---|---|---|---|
| PHP CLI | PHP 8.3.37 | PASS | `/opt/lampp/bin/php -v` |
| Required PHP extensions | PDO, `pdo_mysql`, mysqli, mbstring, openssl, fileinfo, curl, gd, and zip loaded | PASS | `/opt/lampp/bin/php -m` |
| Apache | HTTPD processes running; local request returned HTTP 200 | PASS | `http://localhost/SMART-PETITION-BACKUP/` |
| MariaDB | `mysqladmin ping` returned `mysqld is alive`; PDO connected | PASS | TCP and application PDO checks |
| XAMPP status helper | Apache reported running; status helper reported MySQL not running after a PID-file permission error, despite MariaDB being reachable | PARTIAL | `/opt/lampp/lampp status` |
| Website | Landing page returned HTTP 200 with expected EVSU/login content and security headers | PASS | `curl` and browser snapshot |
| Browser automation | Integrated browser opened the landing page and student login page | PASS | Public pages only; no account login attempted |
| Private upload storage | Present, writable, mode `0730`, outside `/opt/lampp/htdocs` | PASS | Application storage guard and filesystem checks |
| Private PAOS storage | Present, writable, mode `0730`, outside `/opt/lampp/htdocs` | PASS | Application storage guard and filesystem checks |

No administrator command was needed during this run because both web and database services were reachable. If the services become unavailable, the exact user-admin command is:

```bash
sudo /opt/lampp/lampp start
```

For the contradictory status helper, the user-admin validation command is:

```bash
sudo /opt/lampp/lampp status
```

Those commands were not executed with elevation by this audit.

## Live database and migration status

The live read-only connection selected:

```text
DATABASE=evsu_petition_system
DB_VERSION=10.11.19-MariaDB
MAX_SCHEMA_VERSION=33
```

Recorded schema markers:

```text
1, 2, 8, 10, 11, 12, 13, 15, 16, 17, 19, 20, 21, 22, 23, 24,
25, 26, 27, 29, 30, 31, 32, 33
```

Relevant live table presence and row counts were inspected without selecting personal fields:

| Table | State | Rows observed |
|---|---|---:|
| `users` | present | 18 |
| `employees` | present | 14 |
| `students` | present | 4 |
| `petition_groups` | present | 6 |
| `petition_group_members` | present | 8 |
| `group_assessments` | present | 3 |
| `fee_assessments` | present | 4 |
| `payments` | present | 4 |
| `petition_approvals` | present | 14 |
| `paos_documents` | present | 2 |
| `paos_document_versions` | present | 7 |
| `notifications` | present | 10 |
| `audit_logs` | present | 1,207 |

The current payment schema is a legacy/manual payment path: `fee_assessments` link to `payments`; `payments` has provider, provider transaction ID, idempotency key, status, paid/verified timestamps, and receipt reference. There is no separate `assessment_payments` table. The application records manual official-receipt payments through [app/group_accounting.php](../app/group_accounting.php:323), and `group_fully_paid()` sums verified `paid` records per eligible petitioner at [app/group_accounting.php](../app/group_accounting.php:307).

The live configuration points the application at `evsu_petition_system` through [app/config.php](../app/config.php:40). No migration was applied to the live database during this phase.

## Isolated testing foundation

The final workflow run used an explicit disposable clone of the pre-existing synthetic browser fixture `evsu_prereq_browser_20261203`. That fixture is documented as DDL-only plus synthetic accounts and records, has schema marker 33, and contains one active synthetic account for each required workflow role. The clone was named:

```text
Test database: evsu_phase1_synthetic_test_1796322421
Synthetic source database: evsu_prereq_browser_20261203
Synthetic source fingerprint before: 33|15|13|2|4|2|12
Synthetic source fingerprint after:  33|15|13|2|4|2|12
Synthetic source unchanged: yes
```

The fingerprint is a non-sensitive aggregate of schema maximum and selected table row counts. It is not a substitute for a full backup verification, but it confirmed that the isolated run did not change its synthetic source. The disposable database was dropped by the test cleanup trap after execution. The isolated document directory was created with mode `0700` and removed after execution. The source dump was protected with mode `0600` and securely removed after the run.

As a separate diagnostic, an earlier disposable clone was made from the live database only to verify the database-name guard and production fingerprint protection. That run was rejected before the workflow because its name did not satisfy the test’s `test|regression` safety pattern; it was dropped immediately. The final workflow result in this report is from the synthetic fixture clone above, not from the live-data diagnostic clone.

Safety controls used:

- Application environment variables explicitly selected the disposable database and private storage directory.
- The final source fixture was the previously documented synthetic browser database, not `evsu_petition_system`; the cloned source contains synthetic student and employee-role accounts and records.
- The regression script refused the live name `evsu_petition_system` and required a disposable database name containing `test` or `regression` at [tests/test_paos_full_workflow_regression.php](../tests/test_paos_full_workflow_regression.php:4).
- No production `INSERT`, `UPDATE`, `DELETE`, migration, login, email, OTP, payment, or PAOS storage write was issued.
- SMTP variables are configured, so no mail-sending code was exercised. The PAOS student distribution flag is unset/disabled.

## Test result register

| Test ID | Objective | Result | Actual evidence / root cause |
|---|---|---|---|
| P1-01 | Read the five Phase 0 reports first | PASS | Documentation-first review completed |
| P1-02 | Validate PHP runtime and required extensions | PASS | PHP 8.3.37 and required extensions available |
| P1-03 | Run compatible non-writing financial/PDF test | PASS | `tests/test_paos_financial_computation.php` passed |
| P1-04 | Run bundled PHPUnit on PHP 8.3 | BLOCKED | Legacy PHPUnit calls removed `each()`; no new dependency installed |
| P1-05 | Validate Apache and local HTTP reachability | PASS | HTTP 200 from landing page |
| P1-06 | Validate MariaDB and application PDO connectivity | PASS | `mysqld is alive`; PDO selected the live database |
| P1-07 | Validate live schema ledger and relevant migration state | PASS | Read-only schema query completed; highest marker 33, gaps documented |
| P1-08 | Validate XAMPP service-status reporting | PARTIAL | Reachable services conflict with non-root PID-file status output |
| P1-09 | Validate private upload and PAOS storage | PASS | Both directories writable and outside Apache document root |
| P1-10 | Prove isolated database/storage foundation | PASS | Synthetic source clone, explicit database assertion, unchanged synthetic-source fingerprint; production fingerprint also rechecked read-only |
| P1-11 | Execute existing synthetic PAOS workflow regression | FAIL | Reached Campus Director approval/V4, then `paos_can_view()` assertion failed |
| P1-12 | Execute authenticated browser workflow with synthetic accounts | BLOCKED | No isolated browser fixture/session was provisioned; production authentication prohibited |
| P1-13 | Execute HTTP PAOS rendering/download validation | BLOCKED | Test stopped before V5/V6 and no authenticated isolated HTTP session was used |
| P1-14 | Verify VPAA/President, V5/V6, final SHA-256, and student release | NOT TESTED | Downstream assertions were not reached after P1-11 |
| P1-15 | Test new Cashier, GPC, provider, and mock-approval features | NOT IMPLEMENTED | Features are outside the existing application and Phase 1 scope |
| P1-16 | Test PayMongo/GCash transaction behavior | NOT IMPLEMENTED | No provider integration exists; live services were not contacted |

### Classification counts

| Classification | Count |
|---|---:|
| PASS | 9 |
| FAIL | 1 |
| BLOCKED | 2 |
| PARTIAL | 1 |
| NOT TESTED | 1 |
| NOT IMPLEMENTED | 2 |
| **Total registered tests** | **16** |

## Isolated existing-workflow execution

The disposable regression exercised these behaviors successfully before stopping:

1. Synthetic standalone subject identity and prerequisite configuration.
2. Student eligibility resolution and group formation.
3. Instructor assignment.
4. Department Head approval and PAOS V1 generation.
5. Accounting formula-based assessment publication and PAOS V2 generation.
6. Eight individual issued obligations.
7. Payment gating while incomplete.
8. Full manual payment completion with centavo allocation.
9. Proof that payment verification alone does not create Accounting approval.
10. Authenticated Accounting approval and PAOS V3 generation.
11. Campus Director approval and PAOS V4 generation.

The test did not reach VPAA approval, President approval, V5/V6 verification, final PDF SHA-256 assertions, or student download authorization.

### Root cause of the failed assertion

The existing regression test selects active executive users but omits `u.is_active` from the selected actor array at [tests/test_paos_full_workflow_regression.php](../tests/test_paos_full_workflow_regression.php:34). It then passes only `role` and `user_id` to `paos_can_view()` at [tests/test_paos_full_workflow_regression.php](../tests/test_paos_full_workflow_regression.php:146). The application’s `executive_approval_scope()` intentionally rejects an actor with an empty `is_active` field at [app/campus_scope.php](../app/campus_scope.php:24), and [app/paos.php](../app/paos.php:483) delegates executive PAOS visibility to that scope. The session-based approval itself passed, so this is a test-fixture contract defect exposed by runtime execution; it was not corrected during Phase 1.

## Financial and PAOS evidence

The safe pure CLI test passed lecture/laboratory totals, integer-cent allocation, invalid-input handling, subject classification, PAOS financial snapshot/text, and synthetic PDF header generation. The authoritative calculation validates positive rate, positive whole-number duration, subject multiplier, checked multiplication, and half-up cent rounding at [app/group_accounting.php](../app/group_accounting.php:184).

The existing formula remains unchanged. The tested isolated regression used the current six-week path and confirmed the synthetic assessment `PHP 200.44 × 3 × 6 × 1.15` with deterministic allocations before the view assertion stopped the test. The unresolved institutional duration-factor decision between 6 and 18 remains unresolved.

The PAOS schema preserves form ID `EVSU-ACA-F-012`, an immutable control number, append-only version rows, JSON snapshots, file keys, MIME type, file size, and SHA-256 fields in [assets/database/schema/current_schema.sql](../assets/database/schema/current_schema.sql:551). Runtime checks also confirm the application validates stored PAOS file containment and SHA-256 at [app/paos.php](../app/paos.php:562). Full V1–V6 integrity was not claimed because the regression stopped at V4.

## Browser and notification evidence

The integrated browser opened:

- The public landing page, showing Student Login and Employee Login entry points.
- The public Student Login page, showing the login form, signup link, and password-recovery link.

A public-page browser snapshot was captured during the run. No authenticated screenshot was captured because production credentials and production sessions were intentionally not used, and an isolated browser fixture was not available.

No notification or email delivery was invoked. The application contains notification and SMTP infrastructure, but the test environment did not have a configured sink and the PAOS student full-document distribution flag was disabled.

## Git working-tree safety

Git state was checked before and after testing. The pre-existing state was:

```text
Branch: backup-before-format-20261128
Tracked modified paths: 88
Untracked paths: 262
```

No reset, clean, checkout, revert, unrelated overwrite, or application-code edit was performed. The only intended project addition from this phase is this report. The post-report count should therefore be recorded separately from the pre-test baseline because this report itself is an expected new untracked path.

## Production database safety

Production safety verification passed for this phase:

- Live database was selected only for read-only `SELECT`, metadata inspection, and a single-transaction diagnostic dump used to verify the safety guard; the final workflow clone came from the separate synthetic fixture.
- The production aggregate fingerprint was identical before and after the isolated workflow.
- No live migration was applied.
- No live application POST, login, payment, notification, email, OTP, or PAOS document write was executed.
- The only database drop was the explicitly named disposable test database.

## Remaining blockers

1. Repair or replace the existing regression test fixture contract so executive actor objects include the fields required by authorization helpers; do this in the testing phase before treating V5/V6 as verified.
2. Provision a repeatable isolated browser fixture with synthetic credentials and a test notification sink.
3. Execute the authenticated HTTP workflow only against that isolated environment.
4. Complete the V5/V6, PDF hash, authorized student download, cross-group denial, and notification-sink tests.
5. Decide whether the legacy migration replay test remains applicable now that the live database already contains markers through 33; do not replay it against production.
6. Resolve the XAMPP PID-file ownership/status inconsistency through an administrator-controlled service check if operational monitoring requires it.

## Readiness assessment for Phase 2

| Area | Assessment | Basis |
|---|---|---|
| Current runtime stability | **Conditionally ready for isolated testing** | Web and database services respond, but XAMPP status reporting is inconsistent |
| Existing financial computation | **Baseline verified** | Pure calculation test and isolated assessment publication passed; duration policy remains unresolved |
| Existing PAOS workflow | **Partially verified** | V1–V4 reached in an isolated clone; V5/V6 and HTTP release remain unverified |
| New Cashier workflow | **Not ready** | Cashier, assessment publication queue, certification, and related permissions are not implemented |
| Payment simulation | **Not ready** | No isolated mock provider exists; manual OR path is not a provider simulation |
| Future PayMongo/GCash integration | **Not ready for implementation sign-off** | Provider abstraction/webhook/idempotency architecture is not implemented or transaction-tested |
| PAOS automation | **Partially ready** | Existing append-only revisions and storage integrity checks exist; final release validation is incomplete |
| Production deployment | **Not ready** | Runtime is reachable, but the Phase 1 acceptance workflow is incomplete and has a test-harness blocker |

Phase 2 implementation should not begin automatically from this report. The next authorized action should first address the isolated test harness blocker and complete the remaining read-only-safe acceptance baseline. No Cashier, provider, mock approval, GPC, new PAOS release feature, or unrelated UI change was implemented.
