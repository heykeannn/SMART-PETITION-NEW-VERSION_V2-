# Payment Phase 6.1 — Final Certification Acceptance and Closure

**Date:** 2026-12-06 (Asia/Manila)  
**Implementation/test location:** `/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205`  
**Disposition:** **Phase 6.1 isolated acceptance passed for the new certification-document and authorization behavior. Not deployed. Phase 7 not started.**

## Executive result

The Phase 6.1 changes and acceptance tests ran only against disposable synthetic database `evsu_phase4_test_8ed85dfe8e` and a loopback PHP server. The active application files and `evsu_petition_system` were not changed. The active database remained at schema marker 35 with zero GPC tables.

Fresh results are **110 PASS, 0 FAIL, 0 BLOCKED**: 88 automated application/database assertions, 11 authenticated browser acceptance observations, and 11 PHP syntax checks. The earlier Phase 6 106-pass result is historical evidence and is not included in the fresh count. The updated patch passed a dry run and byte-for-byte comparison against a temporary copy of the active baseline after applying the accepted Phase 5 and Phase 6 patches in order.

Second-department access controls passed for Cashier and department-scoped Accounting. Authenticated Student document access and forged POST attempts were denied without changing certification, payment, or petition-approval counts. A new stored certification PDF is returned identically on repeated authenticated downloads; its persistent SHA-256 detects tampering. Accounting approval rejects stale evidence and keeps the certification invalidated after the rejected approval transaction. Concurrent assessment/payment locks serialized a payment change against an approval attempt.

Two legacy in-progress issued assessments in the staging database have no genuine Cashier `published` event and remain ineligible. Ten older synthetic GPC records have no Phase 6.1 immutable-document metadata; five are still marked valid and fail closed rather than receiving a reconstructed PDF. These are staging-only legacy data and require controlled reconciliation before any future deployment that includes GPC. No legacy record was silently rewritten or backfilled.

## Documentation consulted

- [Payment Phase 6 Group Payment Certification implementation report](./PAYMENT_PHASE_6_GROUP_PAYMENT_CERTIFICATION_IMPLEMENTATION_REPORT.md)
- [Payment Phase 5 Group Payment Tracker and Confirmations report](./PAYMENT_PHASE_5_GROUP_PAYMENT_TRACKER_AND_CONFIRMATIONS_REPORT.md)

The Phase 6 report documented 106 earlier passes, the single-department fixture limitation, and the absence of persistent PDF hashes. Phase 5 established the shared payment ledger, private storage, provider-neutral status model, exact-cent calculations, and existing manual Accounting/Cashier workflow. This phase reused that staging foundation and did not repeat the full baseline suites.

## Root causes and changes

### Department authorization gap

The Phase 6 global Cashier read model did not itself constrain groups by the Cashier employee department. Certification required a published assessment, but previously did not enforce the actor’s department before the certification lookup and mutation. Accounting’s document route had a scope check, while authenticated Student access had not been verified.

The staging implementation now uses `gpc_actor_can_access_group()` for Cashier and Accounting GPC reads, detail views, certification requests, Accounting review visibility, and document delivery. Cashier users without a department fail closed. A department-scoped Accounting user is restricted to that department; Accounting with a null department retains the established global scope. The GPC PDF route responds with not-found for out-of-scope documents. The normal role middleware denies Students before document lookup.

### Mutable-on-request certification PDF

Before this phase, the certification route rendered a new PDF from joined live data each time, and the certification row contained no stored-document key or hash. Historical member data or mutable review state could therefore affect subsequent output.

The staging change stores each new PDF once under the existing private upload root in a `gpc/` subdirectory, with mode `0600` and a random opaque key. The directory is mode `0700`, checked to remain below the configured private root, and rejects symlink storage. PDF bytes are rendered from the certification/member evidence snapshot; current Accounting review state is intentionally excluded from the immutable PDF and remains visible separately in the authenticated workflow UI. The database stores the key and SHA-256. Repeated view/download resolves the same file; a missing, malformed, symlinked, corrupted, or hash-mismatched file is rejected. Simulated certification PDFs preserve the `TEST / SIMULATED — NO FUNDS TRANSFERRED` warning and disclaimers that the document is not Accounting approval, a PAOS document, or an official university receipt.

The next available migration was verified as **039** (migration 038 is the existing GPC schema). New staging-only [migration 039](../assets/database/migrations/039_gpc_immutable_documents.sql) adds nullable immutable-document key/hash fields and a unique key index, then records schema marker 39. The GPC readiness guard now requires markers 38 and 39 and the hash column. Migration 039 was applied only to the named disposable staging database; it was not applied to the active database.

### Files changed in private staging

Application and migration files:

- `app/group_payment_certification.php` — GPC schema readiness, department scope, immutable PDF render/store/verify helpers, and transactional document creation.
- `cashier/group_payment_certification.php` — scope-authorized delivery of the stored, hash-verified document; current review state is not regenerated into the immutable file.
- `cashier/payment_monitor.php` — department-filtered GPC list and detail view.
- `workflow.php` — department-scoped Accounting certification review visibility.
- `assets/database/migrations/039_gpc_immutable_documents.sql` — staging-only document metadata migration.

Test-only files:

- `tests/phase6_gpc_acceptance.php` — extended from 26 to 39 assertions for schema 039, second-department scope, PDF integrity/repeat behavior, and persistence of stale invalidation across a rejected approval transaction.
- `tests/phase61_concurrent_approval_payment.php` and `tests/phase61_payment_lock_worker.php` — concurrent payment writer versus Accounting approval locking and stale revalidation.
- `tests/phase61_readonly_integrity.php` — database snapshot/revision checks, GPC hash checks, and fail-closed legacy document checks.
- `tests/phase61_prepare_authz_browser.php`, `tests/phase61_restore_authz_browser.php`, and `tests/phase61_prepare_accounting_browser.php` — temporary synthetic-only browser credentials and exact restoration. These helpers refuse any database identity outside the unique disposable test-name pattern.

No changes were made to the active application, PAOS generator, financial formula, payment ledger, approval hierarchy, or official receipt logic.

## Authorization and browser acceptance

Browser tests used separate Playwright contexts and normal employee/student login routes, with temporary credentials for synthetic accounts only. During the negative scope probe, a synthetic group’s subject was temporarily assigned to a second synthetic department; the saved original department association was restored afterward.

| Test | Actual result |
|---|---|
| Cashier normal authentication and dashboard | PASS — dashboard returned HTTP 200 |
| Cashier direct payment-monitor detail for second department | PASS — HTTP 404 |
| Cashier direct GPC PDF for second department | PASS — HTTP 404 |
| Department-scoped Accounting direct GPC PDF for second department | PASS — HTTP 404 |
| Authenticated Student direct GPC PDF request | PASS — HTTP 403 |
| Forged Cashier certification POST without CSRF token | PASS — HTTP 419 |
| Forged Student POST to Cashier mutation route without CSRF token | PASS — HTTP 419 |
| Database counts across forged POST attempts | PASS — unchanged: 12 certifications, 146 payments, 50 approvals |
| Authorized Cashier download for a new post-039 certification | PASS — HTTP 200, `application/pdf`, valid `%PDF-` header |
| Repeated authorized download | PASS — same 58,185 bytes and same SHA-256, `b4a7be7feddfcf58f4e3825e3908dd109558af20b037eaddbbb7c245cc7648d1` |
| Browser JavaScript errors | PASS — no JavaScript exceptions; console resource errors were the intentional 403/404/419 responses and the pre-existing `/favicon.ico` 404 |

The full browser results are retained in the private staging evidence log at `/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/phase6_1-browser-acceptance.log`. No screenshot was retained because the authenticated pages contained synthetic account/student context; HTTP status, PDF magic, byte length, and browser-computed SHA-256 provide the acceptance evidence without keeping identity-bearing images.

The forged requests were blocked by the existing global CSRF check before route mutation. Role, department scope, and CSRF controls remain enabled; no browser-supplied financial totals or approval decisions were accepted.

## PDF integrity and Accounting approval gate

Fresh tests verified:

- A newly created certification has both immutable-document metadata fields and a matching stored SHA-256.
- Private GPC storage permissions are `0700` for the directory and `0600` for the file.
- Repeated document resolution returns the same path/hash; repeated browser download returns byte-identical content and does not create a second certification.
- Appending synthetic corruption is rejected by the hash verifier. The test restores the exact original bytes in a `finally` block and verifies the original digest afterward.
- The PDF text contains the simulated/no-funds warning where its underlying payments are simulated and states that it is not Accounting approval or an official receipt. It states that current Accounting review is shown separately in the authenticated system.
- Missing, invalidated, stale, or assessment-mismatched certification does not pass the Accounting gate. A valid certification permits only the explicit manual Accounting approval action; certification itself does not write an approval.
- A changed payment snapshot causes the real `process_group_approval()` service to reject Accounting approval. Invalidation remains committed after that rejected request and no new approval row is written.
- A second connection attempting to alter a paid row remained blocked while the Accounting transaction locked the certified evidence. The approval gate evaluated the unchanged snapshot; after the payment writer proceeded, the changed evidence was detected and invalidated before a subsequent approval attempt.
- Two simultaneous certification workers settled as one creation and one safe rejection, leaving exactly one current valid certification.

These are local isolated tests, not production deployment or external payment-provider results.

## Legacy assessment and certification compatibility

Read-only staging inspection found **2** issued legacy assessments without a genuine Cashier `published` workflow event. The service correctly rejects them. No publication event, fee assessment, payment, approval, or certification was fabricated.

Recommended operational reconciliation before any future GPC deployment:

1. Identify the legacy in-progress group and freeze its current assessment version for review.
2. Accounting and Cashier reconcile the existing assessment amount and all verified historical payments against the issued fee-assessment records. Preserve the original assessment and payment rows.
3. If institutional policy authorizes republication, use the actual Cashier publication action to record a current, truthful publication event tied to that existing assessment version. Never backdate or fabricate a historical event.
4. If the existing application cannot publish that legacy state without creating duplicate obligations, stop and use a separately reviewed reconciliation function or defer the group. Do not create another assessment or payment obligation as a workaround.
5. Do not automatically certify or approve a legacy group. Cashier certification and manual Accounting approval remain separate actions after all current gates pass.

Policy decisions still required include whether and how an old valid GPC is to be reissued when its original PDF was never retained, and whether legacy assessments may be republished under an auditable current event.

Migration 039 is additive and leaves old GPC document metadata nullable. In the reused Phase 6 synthetic database, **10** older GPC rows lack immutable document metadata; **5** are still marked valid. The document helper rejects these records for lack of integrity metadata and the route fails closed rather than rendering a new PDF that could be mistaken for the original. No historical PDF was fabricated or silently backfilled. Before any deployment to a database that already has Phase 6 records, the institution must decide whether these records are invalidated/reconciled and newly certified, or handled by a separately authorized migration procedure. This is staging fixture history only; the active database has no GPC tables.

## Regression and fresh result counts

| Suite | Fresh PASS | Evidence |
|---|---:|---|
| GPC authorization, exact amounts, migration readiness, immutable document, stale Accounting gate | 39 | Private `evidence/phase6_1-gpc-acceptance.log` |
| Concurrent certification uniqueness | 2 | Private `evidence/phase6_1-concurrency.log` |
| Concurrent payment writer/Accounting approval locking and revalidation | 5 | Private `evidence/phase6_1-concurrent-approval-payment.log` |
| Phase 5 payment/group regression, including exact-cent allocation and student ownership | 15 | Private `evidence/phase6_1-phase5-regression.log` |
| Read-only PAOS snapshot metadata, valid GPC hashes, Student scope, and legacy fail-closed assertions | 27 | Private `evidence/phase6_1-readonly-integrity.log` |
| Authenticated browser acceptance observations | 11 | Private `evidence/phase6_1-browser-acceptance.log` |
| PHP syntax | 11 | Private `evidence/phase6_1-syntax.log` |
| **Fresh total** | **110** | Logs are mode `0600` under the staging evidence directory |

**PASS:** 110 fresh checks. **FAIL:** 0 unresolved. **BLOCKED:** 0 in-scope acceptance tests. **PARTIAL:** 2 evidence/deployment limitations (legacy pre-039 synthetic GPC rows have no original immutable PDF; physical PAOS files could not be re-hashed from this reused database because its prior PAOS file keys are not present under the currently configured isolated storage root). **NOT TESTED:** no fresh full PAOS generation workflow; Phase 6’s previously passing 63-check PAOS workflow remains historical regression evidence and PAOS application files were not changed in Phase 6.1. **NOT IMPLEMENTED:** none in this scope; production migration/deployment and Phase 7 are intentionally not authorized.

The read-only inspection verified 10 PAOS database revision sequences and final V6 snapshots with approval signatories/financial snapshots. The reused synthetic database’s stored PAOS file keys did not resolve under the current isolated storage directory, so no new claim is made for their physical PDF hashes in this run. The previous Phase 6 regression log did verify all six PAOS PDF hashes at the time of that run. No PAOS rows or files were modified by Phase 6.1.

## Patch and dependencies

Sanitized incremental patch:

`/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/artifacts/PAYMENT_PHASE_6_1_FINAL_CERTIFICATION_ACCEPTANCE.patch`

SHA-256: `27df6118da9683964d2ccb0e2b21f34c1fc273595b11a93d27ebd160fbdbfd94`

Patch dependency/application order for a separately authorized future review:

1. Accepted Phase 5 cumulative patch (`98f7748a17d90cd18f7fa15876a0acd50169465314371365cdcab9bdd3d75c27`).
2. Accepted Phase 6 GPC patch (`71f8ae11acc4e4319327c78b0a766e7f7ef6ff5add536f5e5b74849143161572`), which includes migration 038.
3. This Phase 6.1 incremental patch, including migration 039 and the immutable-document changes.

Migration 039 must follow 038. The patch has repository-relative headers and excludes `.env`, credentials, private storage, synthetic records, logs, and screenshots. Secret-pattern and absolute-local-path checks passed. A dry run was performed against a temporary copy of the latest active project after applying Phase 5 then Phase 6; the Phase 6.1 patch then applied and all 12 implementation/test/migration paths matched staging byte-for-byte. The patch was not applied to the active source tree.

## Production and Git safety

- The active database was checked read-only: selected database `evsu_petition_system`, maximum schema marker **35**, and **0** GPC tables. No production DDL/DML, migration, payment, certification, approval, or PAOS write occurred.
- Migration 039 exists only in the isolated staging database, where markers 38 and 39 each occur exactly once, both document columns exist, and the unique document-key index is present.
- Browser testing used a local staging PHP server bound to `127.0.0.1:8121`, then stopped it. No tunnel or external endpoint was opened.
- Temporary synthetic Cashier, Accounting, and Student password hashes were restored from private snapshots; the temporary subject department association was restored. Synthetic login timestamp/audit events remain ordinary test-only activity. No test credential is included in this report or patch.
- Git status before this report showed 412 changed/untracked entries; final status is 413, accounting for this new report. The active `workflow.php` is already marked modified in the shared worktree and was preserved; this phase did not edit it (all implementation edits were in private staging). No reset, clean, checkout, revert, or commit was used. Existing unrelated changes remain preserved.
- Staging evidence is retained under `/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/` with restrictive file permissions. The Obsidian copy contains this report only, not synthetic credentials or private test evidence.

## Readiness and closure

**Phase 6 isolated acceptance:** **CLOSED for the new authorization, immutable-document, and Accounting-gate behavior.** All required fresh checks passed; legacy synthetic GPC documents without immutable metadata fail closed and are not silently reconstructed.

**Deployment readiness:** **NOT ESTABLISHED.** Before any deployment, review migration 039 with the existing migration 038 package, decide legacy GPC document/republication policy, verify private document storage on the target, and complete separately authorized maintenance/backup/restore and migration gates. Do not apply migrations 036–039 to the active database on the basis of this report.

**Phase 7:** not started. PayMongo external acceptance remains deferred. No Cashier expansion, external payment activation, new approval automation, or active database migration was performed.
