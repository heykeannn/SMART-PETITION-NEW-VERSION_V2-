# Payment Phase 4 — Student Payment Module and Mock Provider

Date: 2026-12-05 (Asia/Manila)  
Outcome: **Phase 4 isolated acceptance complete and closed; not deployed.**

## Executive result

Phase 4 adds a guarded, test-only mock payment path to the existing Student Payment Assessment page. In the private staging copy, a synthetic student initiated a payment, completed the local simulation, received a server-verified test confirmation, and saw the assessment change to `PAID`. Service tests covered idempotency, exact amount/currency validation, replay handling, cross-student denial, concurrency, pending/failed/expired states, and confirmation/notification creation.

No active application files or active database records were modified. The mock provider is unavailable unless the app is in `APP_ENV=test`, the explicitly named disposable Phase 4 database is selected and matches the live connection identity, migration 036 exists, the mock feature flag is enabled, and the HTTP request uses the local staging host. This is not a real payment integration, receipt, institutional revenue event, or deployment authorization.

The follow-up acceptance work recorded below resolves the second-account browser blocker. Phase 4 acceptance is now **PASS / CLOSED for isolated staging**. This does not authorize deployment. No Phase 4.1 work was started.

## Documentation and implementation baseline

Read the current Phase 3.3 deployment/closeout, Phase 3.3.2 final blocker resolution, Phase 3 implementation, payment continuation/recovery audit, and payment workflow roadmap reports. Phase 3.3 reports identify the existing Student Payment Assessment module and legacy Accounting payment verification as deployed behavior; they explicitly reserve mock payments for Phase 4. Existing Accounting, Cashier, approval, and PAOS source in the private Phase 3.3 staging snapshot matched the active Phase 3.3 source before Phase 4 work began.

The isolated source fixture was schema marker 33 and contained synthetic accounts only. A separate private staging copy was created at:

`/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205`

The copy is mode 700. Runtime `.env` and synthetic fixture credentials are mode 600 and remain only in the private staging copy. Staging uses a unique `evsu_phase4_test_*` database, a restricted runtime account, private upload/session/evidence paths, local SMTP sink configuration, disabled PAOS distribution, and `CASHIER_FINANCIAL_WORKFLOW_ENABLED=0`. The test runtime account was verified unable to read the active production database schema. No real emails, OTPs, provider calls, or fund transfers occurred.

## Implementation

The following files were added or changed in private staging only:

- `app/mock_payments.php` — isolated-environment gate, assessment ownership and balance checks, idempotent initiation, simulated-event validation, payment state transitions, confirmation and in-app notification creation.
- `student/student_payment.php` — retains existing assessment/slip display and exposes the mock action only when the fail-closed test gate permits it; adds access to the simulated confirmation.
- `student/payment_start.php` — authenticated, CSRF-protected initiation endpoint.
- `student/mock_payment_checkout.php` — isolated local checkout and test event submission.
- `student/payment_confirmation.php` — owner-scoped system confirmation clearly labelled simulated and not an official receipt.
- `assets/css/student_payment.css` — scoped presentation for the test-only payment controls and confirmation.
- `assets/database/migrations/036_isolated_mock_student_payments.sql` and `assets/database/schema/current_schema.sql` — isolated test ledger/events/confirmation schema; marker 36.
- `tests/phase4_provision_isolated.php`, `tests/phase4_seed_mock_fixture.php`, `tests/phase4_reset_mock_fixture.php`, and `tests/phase4_payment_service_acceptance.php` — guarded disposable setup, synthetic fixture, scoped reset, and acceptance coverage.

The mock payment records use provider `evsu_mock_test`; successful mock rows retain a null `receipt_reference`. Confirmation labels state “SIMULATED TEST PAYMENT CONFIRMATION” and “NOT AN OFFICIAL UNIVERSITY RECEIPT — NO FUNDS TRANSFERRED.” Mock simulation does not invoke or emulate PayMongo/GCash, issue an official receipt, or change any approval/PAOS state.

Payment initiation is limited to the authenticated student’s own issued assessment, for the remaining exact centavo balance. Assessment and payment rows are locked within the transaction. A pending session is reused; request idempotency and unique provider-event constraints prevent duplicate attempts/events. A success is recorded only after the server checks student ownership, session expiry/state, assessment, amount, currency, and current balance. Pending, failed, expired, malformed, cross-owner, and mismatched-amount events do not verify revenue. Confirmation and inbox notification creation are transactional and idempotent.

The existing financial formula, lecture/laboratory multipliers, assessment snapshots, manual Accounting payment workflow, approval hierarchy, PAOS lifecycle, and Cashier workflow were not changed. The duration-factor policy discrepancy remains unresolved and untouched.

## Database isolation and migration

The test database was `evsu_phase4_test_8ed85dfe8e`; the app DB account was restricted to that schema’s runtime DML privileges. The existing synthetic fixture remained the source for database structure/data; synthetic payment cases were reset/seeded only inside the disposable target. Migrations 034–036 were applied only to this isolated database. Migration 036 was then rerun against the same explicitly verified test identity: it completed successfully, all three tables remained present, and schema marker 36 remained exactly once. No migration was run against `evsu_petition_system`.

Migration 036 adds `mock_payment_sessions`, `mock_payment_events`, and `payment_confirmations`, with foreign keys, uniqueness/idempotency constraints, amount checks, and indexes. It is a development/test migration for this phase; it is not approved for active deployment.

## Actual test results

### Service and database acceptance

`tests/phase4_payment_service_acceptance.php` completed with **18 PASS assertions** in the isolated database:

1. Mock feature requires isolated test identity, schema, and explicit flag.
2. Disabled feature flag fails closed.
3. Non-test application environment fails closed.
4. Cashier financial workflow remains disabled.
5. Repeated initiation with the same idempotency key reuses one attempt.
6. Incorrect amount is rejected without payment verification.
7. Successful event and replay are idempotent.
8. Exactly one confirmation is created.
9. Mock payment does not create an official receipt reference.
10. Another student cannot retrieve the confirmation.
11. Successful test payment creates one in-app notification.
12. Two concurrent initiation workers return one payment/session.
13. Pending event replay preserves one pending state.
14. Cross-student event delivery is rejected.
15. A valid pending attempt can complete after server-side verification.
16. Failed and expired outcomes create no confirmation.
17. Failed and expired outcomes never verify revenue.
18. Marker 36 exists exactly once.

Migration 036 repeatability passed on the isolated database. A separate check confirmed a timed-out browser-probe idempotency key created no payment row. This is not a substitute for the blocked second-account browser test.

### Authenticated browser acceptance

Playwright MCP drove the private staging PHP server at `127.0.0.1:8121` using a synthetic student account:

- Login through the existing student login page and authenticated navigation to Payment Assessment: **PASS**.
- Existing issued assessment displays the exact synthetic amount `₱4,149.11`; unpublished assessment remains non-payable: **PASS**.
- Payment initiation opens the isolated mock checkout: **PASS**.
- Local simulated success reaches a server-generated confirmation labelled simulated/not official/no funds transferred: **PASS**.
- Returning to Payment Assessment shows `PAID`, unchanged `₱4,149.11`, and a test-confirmation link: **PASS**.
- Payment Assessment page console errors: **none observed**.
- Direct unauthenticated payment-start access redirects to student login: **PASS**.
- Attempt to authenticate a second synthetic student in a separate browser context timed out before the ownership probe completed: **BLOCKED**. The service-level cross-student confirmation and event-denial assertions passed; browser-level cross-account isolation remains unverified.

Screenshots captured from the actual authenticated staging browser:

- `evidence/student-payment-assessment-before.png`
- `evidence/student-mock-checkout.png`
- `evidence/student-mock-payment-confirmation.png`
- `evidence/student-payment-assessment-paid.png`

They are stored under the private staging `evidence/` directory; they are not fabricated and are not copied into the public project tree.

### Syntax and scope checks

PHP syntax checks passed for all nine modified/added PHP implementation and test files. The active application/payment source hashes for the baseline Student Payment, configuration, and Cashier workflow files still match the starting deployment snapshot; Phase 4 source changes exist only in the private staging copy. The active database was not used for payment tests or writes.

### Result counts

| Classification | Count | Basis |
|---|---:|---|
| PASS | 18 | Service/database assertions above. |
| PASS | 7 | Browser-visible/authentication checks above, including no console errors and unauthenticated redirect. |
| PASS | 9 | PHP syntax checks. |
| PASS | 1 | Migration 036 rerun/readiness check in isolated DB. |
| BLOCKED | 1 | Separate second-account authenticated browser isolation probe timed out. |
| FAIL | 0 | No unresolved failing final assertion. |
| NOT TESTED | 1 | Real provider integration, intentionally outside scope and not implemented. |
| NOT IMPLEMENTED | 1 | PayMongo/GCash, intentionally reserved for later phase. |

Counts are execution assertions/checks, not a percentage or a claim of production readiness. Initial test-harness iterations exposed an audit actor fixture issue, a `proc_open` argument-order issue, and an initiation lock-order deadlock. The fixture and harness were corrected in staging, the lock ordering was adjusted to serialize on the assessment before idempotency lookup, and the final 18-assertion service run passed. These are resolved staging implementation/test iterations, not silently omitted failures.

## Sanitized implementation patch

Patch generated by diffing only the Phase 4 implementation/migration/test allowlist against the Phase 3.3 private staging baseline. `.env`, generated credentials, fixture JSON/passwords, evidence screenshots, logs, and absolute paths are excluded.

- Private artifact: `artifacts/PAYMENT_PHASE_4_STUDENT_PAYMENT_AND_MOCK_PROVIDER.patch`
- SHA-256: `4a5c401216b8647aa48437d23e1d4a60aa64dd81780e60a84f107fb2cf7b4918`
- Size: 686 lines

The patch is for review only. It has not been applied to the active application and is not deployment authorization.

## Safety, limitations, and readiness

- Active application: unchanged by Phase 4 implementation; only this requested report is added to the active project documentation.
- Active database `evsu_petition_system`: no Phase 4 DDL/DML, payment, user, or configuration writes.
- No production credentials, private test credentials, or student personal records are included in the report or patch.
- Local PHP and SMTP-sink processes were used only for isolated staging. No external provider/email transaction was made.
- Private synthetic staging database and evidence are retained for reproducibility; its restricted credentials and synthetic student passwords remain mode 600 inside the mode-700 staging area.
- Second-account ownership checks are now verified in independent authenticated browser sessions; see the final acceptance addendum below.
- This implementation does not enable real online payments, provider webhooks, official receipt issuance, refunds, institutional revenue reconciliation, or production use.

Phase 4 isolated implementation: **ACCEPTED / CLOSED**. Deployment: **NOT AUTHORIZED / NOT PERFORMED**. Phase 4.1: **NOT STARTED**. Do not apply the patch, migration 036, or enable the mock flag in the active application without separate authorization and a dedicated deployment review.

## Final acceptance addendum — fresh follow-up execution

This addendum supersedes the earlier blocked status above. It records tests executed against the private staging copy and its disposable synthetic database on 2026-12-05. Earlier Phase 4 results remain historical; they are not counted as fresh follow-up assertions unless stated.

### Second-account browser blocker: diagnosis and resolution

The first separate-account browser attempt was not an application authorization timeout. The built-in PHP server inherited the XAMPP session save path `/opt/lampp/temp`, which the staging runtime could not write. Session persistence therefore failed and the browser's login/CSRF flow stalled. The test was rerun with PHP's session path set to the dedicated private staging directory `private-sessions` (mode 700). Two independent Playwright browser contexts then authenticated through the normal Student Login flow as synthetic Student A and Student B. No authentication was bypassed.

During the final execution, B completed an ordinary mock payment for B's own assessment (synthetic payment ID 29; confirmation ID 8; ₱1,383.04). A was then tested against B's resources:

- Direct confirmation URL for B: HTTP 404; no confirmation disclosed.
- Direct checkout URL for B's payment: HTTP 404.
- Forged start POST without CSRF: HTTP 419.
- Forged start POST with A's valid CSRF but B's assessment: HTTP 400, “Issued assessment not found.”
- Forged checkout POST with B's payment and a success outcome: HTTP 404, “Payment attempt not found.”
- Read-only database verification: the two forged idempotency keys had zero rows; B's payment remained exactly one paid row with one provider event and one confirmation. Unauthorized requests created no payment, event, or confirmation records.

These results confirm both object ownership and CSRF enforcement. The smallest staging-only application changes were to require CSRF validation on POST in `student/payment_start.php` and `student/mock_payment_checkout.php`; owner and assessment checks remain in place. No production application file was changed.

### Additional payment coverage

The new focused test `tests/phase4_targeted_final_acceptance.php` passed **14 assertions** in the isolated database, covering:

- Mock provider rejection when presented with an active-database identity, before any active DB connection/write.
- Incorrect currency and malformed/incorrect payment reference rejection without verification or extra event creation.
- Provider event reference binding to a single payment, cross-student event rejection, and unauthorized row immutability.
- Failed and expired attempts permitting safe fresh retries, with no confirmation for failed attempts.
- Cancelled payment rejection; repeated payment blocked after the assessment is fully paid.
- No simulated payment receives an official `receipt_reference`.
- Manual Accounting payment rows remain intact and coexist with the synthetic mock payment.
- Cashier's published read model is intact.
- Payment-only attempts do not modify group approval records or the current PAOS revision/hash.

No mock financial writes were made against the active database.

### Accounting–Cashier compatibility and existing workflow regression

A fresh synthetic eight-member group was run with the Cashier workflow enabled by an isolated process environment override (`CASHIER_FINANCIAL_WORKFLOW_ENABLED=1`). This does not change the active `.env` or application configuration. Accounting computed and forwarded the assessment; Cashier reviewed and published it; students saw only their own authorized published payable assessment. At ₱200.44 hourly rate, six synthetic weeks, lecture multiplier 1.15, and the existing formula, the assessment total was ₱4,149.11. Exact centavo allocation was seven shares of ₱518.64 and one share of ₱518.63, totaling exactly ₱4,149.11.

One isolated simulated payment and seven existing manual Accounting payment verifications resulted in a fully paid group. The mock payment changed only its synthetic member's balance; Cashier's read-only verified-payment data matched the ledger. Accounting approval remained unavailable until full payment and was then performed explicitly. Payment success alone did not create an approval. Campus Director, VPAA, and President approvals remained manual and sequential. PAOS revisions V1–V6 were generated in test storage; snapshots, signatory fields, control number, PDF bytes/hash, and group/member document access checks passed. No simulated transaction generated an official receipt.

The derived isolated regression `tests/phase4_accounting_cashier_paos_regression.php` completed with **62 PASS assertions**. It used only synthetic accounts/records and private storage outside the web root. Two test-harness-only corrections were needed: use a private external PAOS upload directory, and mark the synthetic browser actor's email as verified. Neither changed production data or policy.

### Browser evidence and visual capture limitation

The fresh browser acceptance completed **13 checks** across separate student contexts and the synthetic Cashier context: normal Student B payment completion; Student A direct/forged cross-account denials; unchanged ledger evidence; Cashier login/dashboard/detail visibility for the eight-member group; and a synthetic member's normal login and own published payment row only. The Cashier view showed eight payment rows with the expected centavo allocations; the student view showed only that student's ₱518.64 payable/paid amount and zero balance. Existing private screenshots from the earlier Phase 4 browser run remain in staging evidence.

An additional screenshot write from the follow-up browser session was not possible: the browser screenshot tool's allowed output roots exclude the private staging directory. No screenshot was redirected into the active project to work around that restriction. This is an evidence-capture limitation, not a failed functional assertion; the actual page snapshots and browser assertions were inspected.

### Patch and baseline verification

The sanitized Phase 4 patch was regenerated against the current active Phase 3.3 source baseline without applying it. It contains only the allowlisted Phase 4 implementation/migration/test files, including the staging-only CSRF validations. Sanitization excluded `.env`, credentials, private fixture data, test secrets, absolute-path headers, and browser evidence. `patch --dry-run -p1` passed for all 14 patch paths in a temporary private comparison tree seeded from the latest active baseline. No patch was applied.

- Private patch: `artifacts/PAYMENT_PHASE_4_STUDENT_PAYMENT_AND_MOCK_PROVIDER.patch`
- SHA-256: `612d0ba5aeb6c3ac516d4d4a90cb4be653ac9123cb6018dfe73592a6a228154d`
- Final PHP lint: **11/11 files passed** in the private staging tree.
- Migration 036: remains restricted to the disposable Phase 4 database; the previously completed migration acceptance is historical evidence and was not replayed in this follow-up.

### Fresh follow-up result counts

| Classification | Count | Basis |
|---|---:|---|
| PASS | 101 | 14 targeted payment assertions + 62 Accounting/Cashier/PAOS regression assertions + 13 authenticated browser checks + 11 PHP lint checks + 1 sanitized patch dry-run check. |
| FAIL | 0 | No final acceptance assertion failed. Earlier harness iterations were resolved and are described above. |
| BLOCKED | 0 | The separate-account browser test completed after fixing the private PHP session path. |
| PARTIAL | 0 | Mandatory Phase 4 isolated acceptance criteria are complete. |
| NOT TESTED | 1 | Real provider transactions/webhooks are not part of this phase and were intentionally not attempted. |
| NOT IMPLEMENTED | 1 | PayMongo/GCash integration remains reserved for a later authorized phase. |

Historical baseline counts (18 service, 7 browser, 9 syntax, and 1 migration check) are not included in the fresh total above. The previous 35-check Phase 4 report is also historical and not added to this total.

### Final isolation, scope, and closure

- Active app/database: no Phase 4 code, migration, mock payment, test account, or configuration change was applied. Existing active worktree modifications were preserved; no active application code was edited for this follow-up. No migration was replayed.
- Staging: separate database `evsu_phase4_test_8ed85dfe8e`; application/runtime and synthetic data remained in the private staging tree. Private upload storage and PHP session storage are mode 700. Local test server was stopped after execution.
- Financial formula and six-week synthetic fixture: unchanged; the duration-factor policy discrepancy remains an institutional decision.
- Approval, PAOS, manual payment, and notification behavior: preserved and regression checked as stated above.
- Patch remains review-only. No live provider, production transaction, official receipt, or deployment was created.

Final assessment: **Phase 4 isolated acceptance requirements PASS; Phase 4 CLOSED.** Production deployment and Phase 4.1 remain **NOT AUTHORIZED / NOT STARTED**. No subsequent phase is begun by this report.
