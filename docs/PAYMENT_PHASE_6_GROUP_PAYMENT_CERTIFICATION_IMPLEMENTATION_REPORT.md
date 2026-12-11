# Payment Phase 6 — Group Payment Certification and Accounting Approval Gate

Date: 2026-12-05 (Asia/Manila)  
Outcome: **IMPLEMENTED AND ACCEPTANCE-TESTED IN PRIVATE STAGING ONLY. NOT DEPLOYED.**

## Executive result

Group Payment Certification (GPC) and the manual Accounting approval gate are implemented in the private Phase 4/5 staging tree. Migration 038 was applied and re-run only against the explicitly identified disposable database `evsu_phase4_test_8ed85dfe8e`. The active application source and `evsu_petition_system` were not modified. The active database remained at marker 35 with zero Phase 6 GPC tables at the final read-only check.

Fresh automated acceptance evidence totals **106 passing assertions, 0 failures**: 26 GPC functional assertions, 2 concurrent certification assertions, 15 Phase 5 group-payment regressions, and 63 Accounting/Cashier/manual-approval/PAOS regressions. Authenticated Cashier and Accounting browser views were exercised in the isolated staging server; an unauthenticated direct certification-document request redirected to Employee Login; the Cashier page reported zero console errors. One cross-department Cashier-scope browser negative case was not executable because the synthetic fixture contains only one department. See limitations below.

PayMongo external acceptance remains deferred; no external provider request, live credential, or real transaction was used. Phase 7 was not started.

## Implemented architecture

The feature builds on the existing Phase 5 `payments`, fee-assessment, Cashier publication, Cashier read-model, and Accounting approval services. GPC does not create another payment ledger. The new service re-reads and locks the published assessment, individual issued obligations, and payment rows immediately before certification; it derives all totals from database records in integer cents and snapshots the exact member/payment evidence.

The test-only migration creates four InnoDB tables:

- `group_payment_certification_sequences` — year-scoped serialized references.
- `group_payment_certifications` — immutable assessment snapshot header and validity state.
- `group_payment_certification_members` — per-member obligation and verified-payment evidence.
- `group_payment_certification_events` — idempotent audit events, notification records, invalidation, and manual Accounting approval linkage.

Unique constraints protect certification references, one simultaneously valid certification per assessment, and event idempotency. Foreign keys use restrictive deletes; checks enforce positive/consistent centavo totals. Migration 038 was applied, verified, and re-run against the same disposable database; final isolated verification found marker 38 exactly once and all four tables present. No migration was applied to the active database.

Certification references use `EVSU-GPC-YYYY-NNNNNN`. Certification PDF output is generated with the existing TCPDF dependency and lists group/subject, assessment, verified collections, members, cashier, timestamp, current Accounting review state, and snapshot hash. Simulated records are explicitly marked **TEST / SIMULATED — NO FUNDS TRANSFERRED**. The document states it is not Accounting approval, an official university receipt, or PAOS authorization and contains no signature. Cashier and Accounting routes require authenticated role access and the existing department scope; Cashier is not added to the official approval chain or PAOS signatories.

## Workflow and safety behavior

The Cashier Payment Monitoring detail page now presents eligibility and explicit reasons, paid/member counts, exact financial totals, certification status, Accounting review state, and View/Download actions. Certification requires the existing Cashier role, confirmed POST, CSRF validation from the route, Cashier-published assessment, complete member/assessment snapshot, all members fully paid with verified PHP payments, exact agreement between member obligations and group total, zero outstanding balance, and no pending/processing/refunded/excess collection issue. Browser-submitted financial totals are not accepted as evidence.

The Accounting workflow page displays GPC status and totals. With `GPC_ACCOUNTING_APPROVAL_REQUIRED=1`, the existing server-side `process_group_approval()` service requires a current matching valid certification for a new manual Accounting financial approval. It verifies the snapshot again. A stale certification is invalidated and the approval is denied; certification itself never writes an Accounting approval or advances to Campus Director. Cashier remains outside the five-stage manual chain.

Previously completed approvals, published assessments, payments, and PAOS versions are not retroactively rewritten. Existing completed Accounting approvals are displayed as historical approvals. A legacy issued assessment without a Cashier `published` workflow event is deliberately ineligible for GPC and fails closed with a clear reason; such in-progress legacy records need an authorized reconciliation/republication path before certification. No reversal policy or refund action is introduced.

## Files changed in private staging

- `app/group_payment_certification.php` — schema readiness, eligibility, locked evidence, certification creation, snapshot invalidation, Accounting gate, and idempotent notification/audit operations.
- `app/petitions.php` — conditional server-side GPC requirement inside the existing manual Accounting approval service; disabled-mode legacy behavior is retained.
- `workflow.php` — Accounting queue display of GPC status, totals, and review link.
- `cashier/payment_monitor.php` — eligibility/certification display and confirmed Cashier action.
- `cashier/group_payment_certification.php` — authenticated view/download PDF route.
- `assets/database/migrations/038_group_payment_certification.sql` — isolated-schema-only migration.
- `tests/phase6_gpc_acceptance.php`, `tests/phase6_concurrent_certification.php`, `tests/phase6_certification_concurrent_worker.php` — focused automated acceptance and race tests.

Temporary browser fixture prepare/restore helpers were used only in the private staging tree and are excluded from the review patch. Phase 5 source files and accepted PAOS rendering/watermark changes were preserved; `app/paos.php` was not modified by Phase 6.

## Acceptance results

| Suite | Result | Evidence |
|---|---:|---|
| Phase 6 certification eligibility, integrity, Accounting gate, notifications | **26 PASS** | `evidence/phase6-gpc-acceptance.log` |
| Concurrent double certification and database uniqueness | **2 PASS** | `evidence/phase6-concurrency-acceptance.log` |
| Phase 5 group-payment regression | **15 PASS** | `evidence/phase6-phase5-regression.log` |
| Accounting/Cashier workflow and PAOS V1–V6 regression | **63 PASS** | `evidence/phase6-paos-regression.log` |
| PHP syntax checks for all changed PHP/service/test files | **8 PASS** | Command output verified during this run |
| Migration 038 isolated repeatability/schema check | **PASS** | Identity checked before execution; marker count 1 and four expected tables afterward |
| Authenticated Cashier certification view/download | **PASS** | Actual isolated browser page and downloaded PDF |
| Authenticated Accounting GPC review view | **PASS** | Actual isolated Accounting browser context |
| Unauthenticated direct certification URL | **PASS** | Redirected to Employee Login |
| Cashier page console errors | **0** | Playwright console query |

The eight-member synthetic assessment totaled **PHP 4,149.11**: seven obligations of **PHP 518.64** and one of **PHP 518.63**. The suite rejected zero-paid, partially paid, unresolved, refunded, and excess/duplicate collection states; rejected non-Cashier certification and missing confirmation; prevented repeat certification/duplicate Accounting notification; rejected missing, invalidated, and stale certifications; and confirmed that only an explicit manual Accounting action can create the approval event. Rollback-only rejection and approval probes preserved approval rows.

### Browser and PDF evidence

Evidence is retained under the private staging directory `/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/evidence/` with restrictive permissions:

- `phase6-certification-eligibility.png` — Cashier eligibility failure for a legacy assessment lacking a Cashier publication event; capture is limited to the certification message.
- `phase6-cashier-gpc-final.png` — authenticated Cashier payment monitor with a valid certification and financial totals.
- `phase6-accounting-certification-review.png` — authenticated Accounting review state.
- `phase6-group-payment-certification-final.pdf` — actual authenticated browser download; SHA-256 `4a1048759e5975590d1569c142be44db1ebde2e66a834c0408fd49d55646a1c5`.
- `phase6-paos-regression.log` — six PAOS revisions generated in the isolated regression, each existing PDF SHA-256 verified.

The downloaded two-page A4 PDF passed `%PDF-`/`pdfinfo` checks and text inspection for its simulated label, certification reference, PHP 4,149.11 total, all eight member amounts, Accounting review and snapshot hash, and no-official-receipt/no-signature notice. The recorded SHA-256 identifies the captured evidence file; the generated certification PDF is not persisted as a separately database-hashed artifact.

The authenticated Accounting fixture was temporarily staged for the review screenshot and restored afterward using the matching saved synthetic fixture. The Phase 4 regression also rewrites a local browser fixture file; it was restored from a byte-identical private copy and verified with `cmp`. Neither operation touched production accounts or data.

## PAOS and existing workflow regression

The 63-assertion isolated regression exercised student eligibility, Department Head approval and instructor assignment, Accounting computation and forwarding, Cashier publication, eight individual obligations, one verified simulated payment and seven manual payments, payment completeness gating, manual Accounting approval, Campus Director, VPAA, and President approvals. It verified PAOS V1–V6, stable control number, eight petitioner records, five authorized signatories, exact financial snapshots, all six stored PDF hashes, and unchanged historical snapshots/PDFs after an instructor-rate update. Payment alone did not approve the petition. No official receipt was assigned to the simulated payment. No real email or notification delivery was invoked.

The test uses the existing six-week fixture and existing lecture multiplier; it does not settle the institutional duration-factor discrepancy. The active/staging PAOS renderer baseline was checked before regression; the renderer was not changed.

## Status counts and limitations

- **PASS:** 106 automated assertions; isolated migration re-run; Cashier and Accounting browser review; unauthenticated route denial; zero Cashier console errors.
- **FAIL:** 0.
- **BLOCKED:** 1 requested negative scope scenario — cross-department Cashier authorization could not be executed because the synthetic database has no second department. Role enforcement and existing department-scoped service calls remain in place; this specific negative is not claimed as passed.
- **PARTIAL:** 1 — PDF content and downloaded artifact hash were checked, but no persistent generated-PDF checksum is stored in the GPC database.
- **NOT TESTED:** 1 — authenticated Student-role direct access denial to the certification PDF; unauthenticated direct access was tested and denied.
- **NOT IMPLEMENTED (by design/out of scope):** PayMongo/GCash live integration, deployment of migration 038, deployment to active application, refunds/reversals, automatic approvals, and Phase 7.

There is an operational compatibility boundary for legacy assessments that lack a recorded Cashier publication event. GPC fails closed instead of assuming the legacy `issued` state proves Cashier publication. The staging work does not define a production conversion policy for those in-progress assessments.

## Sanitized cumulative patch

Private staging artifact: `/home/kean/.local/share/evsu/phase3_staging/phase4-staging-20261205/artifacts/PAYMENT_PHASE_6_GROUP_PAYMENT_CERTIFICATION.patch`  
SHA-256: `71f8ae11acc4e4319327c78b0a766e7f7ef6ff5add536f5e5b74849143161572`

The Phase 5 accepted patch and Phase 6 patch were applied in sequence to a throwaway copy of the current active baseline. All nine Phase 6 application, migration, and acceptance-test files matched the private staging files byte-for-byte afterward. Patch headers use repository-relative paths. `.env`, credentials, private storage, generated PDFs/screenshots, and fixture secrets are excluded. The Phase 6 patch is a review artifact only and was not applied to the active project.

## Production/active project safety

- Read-only active DB verification returned `evsu_petition_system`, maximum schema marker **35**, and **0** Phase 6 GPC tables.
- No active database DDL/DML, account change, migration, payment, approval, or PAOS write was performed for Phase 6.
- No application source file in the active project was changed. The only requested active-project deliverable is this report.
- The staging migration and all simulated payment/certification writes are confined to `evsu_phase4_test_8ed85dfe8e` and synthetic records.
- Existing Git dirty/untracked work was preserved; no reset, clean, revert, or commit was performed.
- The isolated PHP development server was stopped after browser checks.

## Readiness

**Private staging implementation:** acceptance passed for all executed automated and browser scenarios.  
**Deployment readiness:** not authorized or established. Migration 038 and the cumulative patch remain staging-only. Before deployment, review the migration against the actual target schema, resolve the legacy publication-event policy, add a second-department authorization fixture and authenticated Student denial case, and complete normal backup/maintenance/recovery gates under separate authorization.  
**PayMongo:** external acceptance deferred.  
**Phase 7:** not started.
