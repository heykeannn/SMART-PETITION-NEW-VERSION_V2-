# Payment Phase 3.1 — Final Acceptance and Deployment Readiness

Date: 2026-12-04 (Asia/Manila)  
Outcome: **Phase 3.1 acceptance passed in private staging. Production deployment is not ready and was not attempted.**

## Executive result

The Phase 3.1 work had not previously been accepted: no Phase 3.1 report or durable completion record was present. The Phase 3.2 preview report said that a Phase 3.1 browser run was in progress or of unknown ownership. This report records the targeted tests actually completed against the existing private Phase 3 staging copy and fresh disposable synthetic database clones.

The outstanding return/correction/re-forward path passed. An eight-member synthetic group was assessed using the unchanged calculation and published with exact-cent allocation. Two independent PHP workers raced to publish; one committed and one was rejected. Duplicate publication did not create additional obligations or events. Cashier deactivation blocked normal login. Migration 035 readiness was false before the migration and true after it; applying migration 035 twice to an isolated clone was repeatable and preserved the checked historical records. The existing PAOS/notification regression passed.

No active application code or active database records/schema were changed. Migration 035 remains unapplied to `evsu_petition_system`. Phase 3.1 staging acceptance is **PASS**; production deployment readiness is **NOT READY**.

## Documentation and prior-state verification

Reviewed:

- [Payment Phase 3 implementation report](./PAYMENT_PHASE_3_ACCOUNTING_AND_CASHIER_IMPLEMENTATION_REPORT.md), including its 77 historical PASS outcomes and its explicit gaps for Cashier return/re-forwarding and multi-member allocation.
- [Payment workflow continuation and recovery audit](./PAYMENT_WORKFLOW_PROJECT_CONTINUATION_AND_RECOVERY_AUDIT.md), for the verified database and existing workflow boundaries.
- [Payment Phase 3.2 Cashier account and UI preview report](./PAYMENT_PHASE_3_2_CASHIER_ACCOUNT_AND_UI_PREVIEW_REPORT.md), which stated that Phase 3.1 had no accepted report and deployment was blocked by concurrent work.

The existing full workflow staging copy at `/home/kean/.local/share/evsu/phase3_staging/phase3-ruJIxy` was reused. The separate Phase 3.2 preview copy was not merged or changed. Phase 3.1 changes in staging were limited to the browser regression harness and a new isolated eight-member acceptance script; no application business logic was changed.

## Isolated test environment and safety

Two fresh test databases were provisioned from the documented synthetic fixture with `tests/phase11_environment.php`. Each runtime account was restricted to DML on its uniquely named disposable database; an explicit identity check confirmed `SELECT DATABASE()` matched that disposable name, and a production-database access attempt was denied. The fixture helper verified that source users were synthetic. No production personal records were copied.

The HTTP test environment used loopback-only staging servers, separate private upload/session/temp directories, `sendmail_path=/bin/false`, and the local SMTP sink. Browser sessions used synthetic student and employee accounts. No real email, OTP, payment-provider transaction, or institutional receipt was created.

The first clone ran migration 034 and 035 for workflow tests. The second clone tested readiness before migration 035, then applied migration 035 twice. Both test-created databases and runtime accounts were removed by the safety helper after it compared every active production table fingerprint with the pre-test snapshot. Both fingerprint comparisons passed. Test screenshots, PDF, test results, schema baselines, and query evidence remain in private storage; credentials and environment files were not copied there.

## Results

### Accounting return, correction, and re-forward

The authenticated browser workflow completed these four additional assertions:

1. Cashier returned the forwarded assessment with a reason recorded in the workflow event history.
2. The returned assessment became editable by Accounting.
3. Accounting changed the synthetic draft from six to seven weeks and forwarded it again.
4. The event history retained `forwarded → returned → forwarded`; publication later appended exactly one `published` event.

Database evidence for the tested group confirms that sequence and the return reason. The corrected one-member assessment was ₱4,840.63. The subsequent publication preserved the corrected snapshot. The six-week fixture is synthetic only; the institutional duration policy conflict between 6 and 18 remains unresolved.

### Eight-member allocation and concurrency

The isolated service-level test created a new group from eight active synthetic students and invoked the existing Accounting and Cashier services. The unchanged synthetic Lecture computation used the fixture rate ₱200.44, 3.0 units, six weeks, and multiplier 1.15, producing **414,911 cents**. The persisted eight allocations were:

`51,864 × 7 + 51,863 × 1 = 414,911 cents`

Two separate PHP processes concurrently called the authorized publication service for the same forwarded assessment. Exactly one publication committed; the competing request was rejected after state revalidation. The database contained eight issued obligations, one `published` event, and no duplicate rows. A subsequent sequential retry was also rejected without changing those counts.

The isolated test emitted nine PASS assertions covering database identity, eight eligible members, formula persistence, exact allocation, forwarded state, concurrent winner/loser behavior, persisted share equality, one publication event, and duplicate retry prevention.

### Cashier deactivation and authorization

The Super Admin UI deactivated the synthetic Cashier. A normal employee login attempt remained on the login page and did not establish a Cashier session. Reactivation restored the expected isolated login. The browser suite also confirmed the existing role boundaries: Student and Accounting could not access Cashier routes; Cashier could not access Accounting payment/assessment operations, Super Admin rate authority, or official workflow approval routes.

### Migration 035 readiness and compatibility

On the second isolated marker-34 clone, `cashier_schema_ready()` returned false before migration 035. Migration 035 was then applied twice. The migration acceptance test verified marker 35, the Cashier role enum without Cashier in the approval-role enum, the InnoDB event table, expected indexes and foreign keys, and unchanged fingerprints for eight historical assessment/payment/approval/PAOS tables. The guard returned true after migration. No migration was applied to the active database.

### Browser, PAOS, and notifications

The final authenticated Playwright run recorded **59 PASS, 0 FAIL**. It covered Super Admin/Cashier account access, Cashier queue and publication behavior, Student Payment visibility, the existing manual payment and approval sequence, PAOS V1–V6, final notification visibility, authenticated preview/download, PDF response SHA-256 verification, stale-version and cross-group denials, distribution-disabled denial, and role restrictions. The return/re-forward assertions were executed in the preceding successful segment and are separately evidenced by the database event sequence above.

The targeted existing PAOS notification/release regression passed **15/15** assertions, including eligible-recipient matching, retry idempotency, recovery of one missing notification without duplicates, and denial under disabled distribution, incomplete/invalid PAOS, or invalid document hash conditions.

The final synthetic PDF is retained privately. Its SHA-256 is recorded in the accompanying `SHA256SUMS`; the browser suite also verified the downloaded PDF hash against the server-provided hash header. Screenshots include the Student submission, Cashier account/dashboard, approval stages, final notification, and authorized final PAOS view.

## Test classifications

| Classification | Count | Scope |
|---|---:|---|
| PASS | 90 acceptance assertions | 59 final browser + 4 return/re-forward + 9 eight-member/concurrency + 15 notification + 3 migration/readiness checks |
| FAIL | 0 remaining application failures | Final accepted runs; exploratory harness failures described below were corrected and rerun |
| BLOCKED | 0 Phase 3.1 staging acceptance tests | All requested staging test paths above were executed |
| PARTIAL | 1 deployment-readiness assessment | Production deployment was not part of this authorization; active app/schema remain unchanged |
| NOT TESTED | 1 active-production Cashier workflow | Cashier is not deployed in the active application, and active changes were expressly prohibited |
| NOT IMPLEMENTED | 1 future provider integration area | PayMongo/GCash remain outside this phase and were not integrated |

Additional validation: 14 staged PHP files passed syntax checks; the Playwright script passed `node --check`; a sanitized in-memory unified diff for 14 selected implementation/migration paths passed `patch --dry-run` against the active project; two production full-row fingerprint checks passed.

During harness development, four transient failures were observed and corrected: a brittle inactive-login message-text assertion, a missing current-password field in the forced-password-change helper, an assessment ID captured before its first save, and a duplicate-publication request that read CSRF from a page without a form. These were test-harness defects, not accepted application failures. The final browser run and the subsequent database evidence passed.

## Staging patch validation and security limitation

The selected Phase 3 implementation and migration files were diffed against the current active project and passed a dry-run patch application without writing to the active worktree. The old `PAYMENT_PHASE_3_PRIVATE_STAGING.patch` artifact itself was **not applied**: inspection found absolute-path diff headers and a `.env` hunk containing secret material. It is not a safe shareable/deployment patch. The secret values are intentionally not reproduced in this report or evidence. Keep that artifact private and rotate any credentials represented in it before sharing or distributing the artifact. A clean, reviewed deployment patch excluding environment files must be produced as a separate deployment-preparation action.

The active worktree remains substantially dirty. The pre-existing Phase 3.2 report also records overlapping edits in shared authentication and Super Admin account-management integration points. No rebase, merge, reset, cleanup, or revert was performed. The private full Phase 3 tree and Phase 3.2 preview remain separate.

## Active project and database safety

- Final read-only application query returned active database `evsu_petition_system` at schema marker 34.
- Local employee-login HTTP smoke returned 200; Apache and MariaDB were running.
- Migration 035, Cashier role DDL, test accounts, test payments, and test PAOS records were confined to the disposable clones.
- Production full-row fingerprint verification passed twice; the test helper then removed only the databases and runtime accounts created by these test executions.
- No active application business-logic file was edited. No production rows, rates, approvals, payments, PAOS documents, notification settings, or schema were changed.
- No destructive Git command was used. Existing uncommitted work was preserved.

## Durable private test evidence

Evidence is retained outside the web root, mode 0700, at:

`/home/kean/.local/share/evsu/phase3_staging/phase3-ruJIxy/evidence-phase3-1/run-20261204/`

It contains the final browser results, representative screenshots, generated synthetic PDF, eight-table migration baselines, sanitized database verification output, readiness results, and SHA-256 manifest. It does not contain test credentials or `env.json`/`env.sh` files.

## Readiness assessment and stopping point

| Area | Assessment |
|---|---|
| Phase 3.1 acceptance in private staging | **PASS** |
| Cashier return/correction/re-forward | **PASS** |
| Eight-member exact-cent publication and concurrency | **PASS** |
| Cashier deactivation/authorization | **PASS** |
| Migration 035 isolated compatibility/readiness | **PASS** |
| PAOS V1–V6 and notification regression | **PASS** |
| Active application/database | **UNCHANGED; marker 34; migration 035 pending** |
| Production deployment readiness | **NOT READY** — patch artifact must be sanitized/reviewed, overlapping active work reconciled, and separate deployment authorization/safety gates completed |
| Phase 4 | **NOT STARTED** |

No Cashier code was merged into the active application, migration 035 was not deployed, and Phase 4 was not started. This report completes Phase 3.1 acceptance only.
