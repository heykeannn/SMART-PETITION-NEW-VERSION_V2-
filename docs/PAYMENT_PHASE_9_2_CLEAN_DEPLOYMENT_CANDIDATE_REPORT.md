# Payment Phase 9.2 — Clean Deployment Candidate Integration

Date: 2026-12-06 (Asia/Manila)  
Outcome: **Private deployment candidate assembled and acceptance-tested; not deployed.**

## Executive result

A single sanitized candidate patch was reconstructed against a fresh copy of the current active source. It contains the provider-neutral student payment confirmation, Cashier payment monitoring and Group Payment Certification (GPC), Accounting’s optional certification gate, and the accepted PAOS finalization/watermark changes. The accepted test/demo implementation remains in its separate private staging tree and was not merged into this deployment candidate.

Final targeted acceptance: **138 PASS, 0 application failures, 0 blocked checks**. This comprises migration/schema validation (39), the manual Accounting–Cashier–payment–approval–PAOS workflow (66), concurrency checks (2 + 5), and authenticated browser acceptance (26). These are private synthetic-staging results, not production deployment evidence.

The patch applies cleanly to the captured active-source baseline and reconstructs the tested candidate files byte-for-byte. Active application files and `evsu_petition_system` were not modified. Phase 10 and production deployment are not authorized by this report.

## Knowledge sources and baseline

Read and cross-checked the latest relevant project and vault reports:

- `PAYMENT_PHASE_9_1_FINAL_DEPLOYMENT_READINESS_REPORT.md` — its project and Obsidian copies were byte-identical. Phase 9.1 records 88 fresh passes, the historical concurrency review, and the previous inability to produce a clean candidate.
- `PAYMENT_PHASE_9_FINAL_END_TO_END_ACCEPTANCE_REPORT.md` — accepted system baseline and 143 fresh passes; one supplemental test was subsequently resolved in Phase 9.1.
- The Phase 4–8 payment, GPC, executive-demo, and PAOS implementation reports were consulted only for patch dependency and separation decisions.

The active project baseline is schema 35; the accepted synthetic integration candidate is schema 40. The deployment candidate intentionally targets the active schema-35 application baseline and adds only migrations 036–038. It does not require or include schema 039/040.

## Candidate artifact and integrity

- Sanitized unified patch: `/home/kean/.local/share/evsu/phase3_staging/phase9_2-release-20261206/PAYMENT_PHASE_9_2_CLEAN_DEPLOYMENT_CANDIDATE.patch`
- Patch SHA-256: `212df9219a74fc82fb427d8d253b831dd7508dfbb9ab9cf016ee7571fe94169a`
- Separate watermark dependency copy: `/home/kean/.local/share/evsu/phase3_staging/phase9_2-release-20261206/evsu_paos_watermark.png`
- Watermark SHA-256: `b52ab43e42c57ebe8dc520b9694ef6c3f9b004bada3b699a9cfb5b1947eecb03`

The watermark asset already exists in the active project and its bytes match the candidate dependency copy. It is supplied separately for dependency verification; it is not duplicated in the source patch.

The patch contains 16 source/migration files. It excludes `.env` files, credentials, synthetic fixtures, tests, generated documents, private uploads, and demo-only modules. A fresh patch check passed, and applying it to a clean copy of the active baseline produced byte-identical candidate files. The patch is one incremental artifact; do not layer the older Phase 4/5 cumulative patch or Phase 6/6.1/7/8 patches on top of it.

## Deployable versus test-only scope

| Included in this candidate | Excluded and kept isolated |
|---|---|
| Provider-neutral system payment confirmations for existing manually verified payments; these are not official university receipts. | Mock payment provider, simulated payment routes/events, and PayMongo/GCash adapters or API credentials. |
| Student view of authorized published assessments, payment history/status, and provider-unavailable/manual-payment guidance; no online “Pay Now” initiation. | Test-only synthetic payment fixtures, test secrets, browser fixtures, SMTP capture, and private documents. |
| Cashier payment monitoring, certification and confirmation read paths; GPC evidence and immutable-document support. | VPAA/President mock auto-approval and executive automation; these remain only in the separately preserved authorized isolated demonstration. |
| Manual Accounting payment recording, exact centavo accounting, and explicit Accounting approval behind the GPC gate when enabled. | External provider acceptance, real transactions, and any automatic financial or academic approval. |
| Existing five-stage manual approval hierarchy and PAOS V1–V6, “Ready for Signature” presentation, and EVSU watermark integration. | Migration 039/040, migration 036–038 application to the active database, and Phase 10. |

The test-only executive and payment demonstrations were not deleted or modified; they were not included in the patch. The production candidate contains no mock provider routes or executive automation. A simulated GPC label path was removed from the candidate renderer so production-issued GPC PDFs cannot be switched to a simulated form by a caller argument.

## Included migrations

The isolated source was schema 33 and was migrated with 034/035 plus the candidate migrations. The production deployment sequence, if separately authorized, is:

1. Confirm active schema 35 and a verified pre-deployment backup/restore rehearsal.
2. Apply migration 036, `provider_neutral_payment_confirmations`.
3. Apply migration 037, provider-neutral `group_payment_certification_*` tables and constraints.
4. Apply migration 038, immutable GPC document key and SHA-256 metadata.
5. Apply the single sanitized application patch.
6. Perform the authorized non-mutating smoke suite; enable the GPC Accounting gate only as a separately controlled rollout setting.

The three candidate migrations use idempotent table/marker creation; migration 038 uses `ADD COLUMN/INDEX IF NOT EXISTS`. A fresh synthetic schema-35-equivalent clone accepted 036–038, verified expected tables, indexes and foreign keys, and passed the repeat/interrupted-marker replay checks. Historical projections for 15 tables were unchanged at migration time. The 63-table/1,627-row backup restore rehearsal also returned matching full-row fingerprints.

The source synthetic schema had no historical `PET-YYYY-NNNN` references. Therefore it cannot establish real historical annual counter maxima for migration 034. Existing Phase 2.2 sequence-generation evidence remains the applicable concurrent-reference test; this phase did not change that generator. Do not infer that the empty-source sequence assertion independently proves seeding against production history.

## Fresh acceptance results

| Suite | Fresh result | Evidence location |
|---|---:|---|
| Schema/migration acceptance on a fresh synthetic schema-35-equivalent clone | 39 PASS | Candidate `evidence/phase92-migration-clean-rerun.log` |
| Eight-member Accounting–Cashier–manual payment–GPC–five-stage approval–PAOS workflow | 66 PASS | Candidate `evidence/phase92-workflow-rerun.log` |
| Concurrent GPC certification | 2 PASS | Candidate `evidence/phase92-gpc-concurrency-rerun.log` |
| Payment mutation versus Accounting approval locks/staleness | 5 PASS | Candidate `evidence/phase92-payment-accounting-concurrency-rerun.log` |
| Authenticated browser workflow, role access, payment confirmation, PAOS release and console check | 26 PASS | Private browser `evidence/browser-results.json` and screenshots |
| **Total fresh targeted assertions** | **138 PASS** | Private staging only |

The eight-member financial fixture preserved the current computation and centavo allocation: PHP 200.44 × 3 units × 6 fixture weeks × 1.15 produced PHP 4,149.11, allocated as seven PHP 518.64 obligations and one PHP 518.63 obligation. Six weeks is a test fixture, not a resolution of the institutional 6-versus-18 duration policy.

The workflow generated PAOS V1–V6 through five manual approvals, preserved the same control number, verified all six stored PDF SHA-256 hashes, checked automatic signatories, and proved that published financial snapshots and historical PAOS PDFs did not change after a synthetic rate update. Payment and GPC did not approve petitions by themselves.

Browser acceptance used separate authenticated synthetic Student, Cashier, Department Head, Accounting, Campus Director, VPAA, President, and Super Admin sessions on loopback-only isolated servers. It checked student-owned system confirmation, cross-member denial, Cashier scope, no payment-provider initiation routes, release-enabled and release-disabled PAOS access, and zero browser console/page errors. Actual screenshots and evidence remain in the private staging evidence directory and are not copied into the public project docs or Obsidian vault.

The first refreshed browser attempt detected a missing modal script in the older candidate snapshot. The latest active modal script and related active student-detail files were carried into the private candidate; the final 26 assertions passed. One subsequent login retry was rate-limited by the synthetic fixture’s existing 10-attempt policy; only that isolated account/IP rate-limit bucket was reset in the disposable database before the successful final browser run. No authentication control was changed.

An attempted migration rerun against the already-used workflow database correctly failed the test’s unchanged-source-record precondition because workflow fixtures had since added records. It was not counted as a migration pass or product failure. The migration suite was rerun on a fresh isolated clone and passed all 39 assertions.

### Concurrency review

Phase 9.1 reviewed five historical concurrency categories. This phase freshly reran the two areas affected by GPC payment evidence and Accounting approval: GPC certification (2) and payment-versus-Accounting locking/staleness (5). Duplicate Cashier assessment publication and concurrent payment initiation/event replay retain Phase 9.1 evidence; this provider-neutral candidate adds no online initiation/webhook path and does not alter publication locking. Petition-group reference allocation retains Phase 2.2 evidence; the generator is unchanged. These inherited results are not counted in the 138 fresh assertions.

## Encrypted backup and restore rehearsal

A private staging rehearsal—not a production backup—covered the deployable source candidate, synthetic database, test configuration, EVSU watermark asset, and 77 synthetic private document files. The archive was encrypted with AES-256-CBC/PBKDF2 (600,000 iterations); the random key is held separately in restricted private storage and was never placed in chat, project docs, or the patch.

- Encrypted rehearsal archive: `/home/kean/.local/share/evsu/phase3_staging/phase9_2-release-20261206/backup-rehearsal/rehearsal-bundle.tar.gz.enc`
- Archive SHA-256: `fa0596a8fbba88d79168aad7e785a088e683be94bf7d06db4bf381186cfa7250`
- Checksum verification: PASS (`sha256sum -c`).
- Restore target: a newly generated disposable `evsu_phase9_2_restore_*` schema, not `evsu_petition_system`.
- Restore outcome: 63 base tables and 1,627 rows had identical full-row fingerprints; restored schema markers were 24–38; source and restored candidate files were byte-identical; the 77-file synthetic document tree compared identically.
- Plaintext dump/config/archive intermediates were securely removed after the rehearsal. The encrypted archive, checksum, and separately protected key remain in private staging.

This rehearsal validates the process on synthetic data only. It does not replace a new production backup, production restore rehearsal, maintenance window, or database-owner authorization immediately before deployment.

## Legacy assessment reconciliation

Do not fabricate Cashier publication events for assessments issued before Cashier publication existed. Do not create duplicate fee obligations, alter existing verified payments/receipts, recalculate historical assessments, backdate certifications, or auto-certify completed legacy groups.

Recommended controlled procedure, requiring written institutional authorization:

1. Inventory legacy assessments by petition group, assessment version, existing payments, and approval/PAOS state using read-only queries.
2. Preserve completed approvals and issued/paid historical snapshots as legacy records; leave their historical publication event absent.
3. For in-progress groups, have Accounting and Cashier jointly verify the original assessment and outstanding balance against existing payments. Record an explicit, prospective reconciliation decision with an audit trail; do not represent it as a historical publication.
4. If policy requires a newly published assessment, create a new version only after confirming no duplicate obligation and retaining all previous versions/payments. Require a new Cashier publication action and fresh Accounting review as policy directs.
5. Require current verified payments and a valid new GPC before any newly gated Accounting approval. Never certify a legacy group solely because it was previously paid or approved.

Institutional policy must define which in-progress legacy groups are grandfathered, reissued, or excluded from new GPC processing, and whether a system confirmation accompanying a manual official receipt is desired.

## Deployment, feature flags, and rollback readiness

This report did not deploy code or migrations. A future authorized release should:

1. Schedule a maintenance window and verify all application/database writers are quiesced.
2. Create encrypted, access-controlled backups of the complete application, active database, configuration, and private PAOS/GPC storage; verify hashes and restore them to a private recovery environment before proceeding.
3. Verify schema 35, migration absence, the exact accepted patch SHA-256 above, and that the patch dry-run is clean against the then-current source.
4. Apply migrations 036–038 in order, then the patch. Do not apply old Phase 4/5/6/7/8 patches separately.
5. Keep online provider/payment features absent. Preserve manual Accounting payments. Retain the existing Cashier feature setting; set `GPC_ACCOUNTING_APPROVAL_REQUIRED=1` only after the authorized legacy-data and operational policy decision, and verify the setting from protected configuration without logging it.
6. Run non-mutating role, assessment, payment-confirmation, GPC, approval, PAOS-hash, and notification smoke checks before restoring traffic.

If application verification fails, keep the maintenance window in place and restore the pre-release application snapshot after reviewing any writes. Migrations 036–038 are additive: do not automatically drop their tables or restore a production database as rollback. A production database restore requires separate authorization and reconciliation of any writes since backup. Do not enable PAOS distribution or an external payment provider as part of rollback/recovery.

## Safety, limitations, and readiness

- **Active application:** no application/business-logic file was modified by this phase. The patch and all candidate changes are outside the active project tree; the only project-tree deliverable is this report.
- **Active database:** no connection or write was made to `evsu_petition_system`. The isolated runtime account was verified unable to read that database. No active migrations, payments, accounts, approvals, PAOS documents, or settings were changed.
- **Git:** no reset, clean, checkout, revert, commit, or push was performed. At final capture, `git status --short` reported 430 entries (96 tracked modifications and 334 untracked entries). These include substantial pre-existing work; this task added only this report inside the project. No active application/source file was edited by this task.
- **External payments:** PayMongo/GCash are not integrated or tested; there is no online Pay Now control in this candidate. No real or simulated transaction occurred.
- **Institutional decisions:** 6-versus-18 duration policy; official receipt/payment-confirmation wording and authority; legacy in-progress assessment treatment; GPC rollout gate and operational ownership remain prerequisites.
- **Phase 10:** not started.

| Readiness area | Assessment |
|---|---|
| Clean provider-neutral candidate and patch application | **READY FOR REVIEW** — one patch, exact-source dry-run and byte comparison passed. |
| Isolated schema/workflow/browser acceptance | **PASS** — 138 fresh assertions; synthetic only. |
| Production deployment | **NOT AUTHORIZED / NOT READY TO EXECUTE** — requires a separate approved maintenance window, production backup and restore rehearsal, legacy-policy decision, and deployment authorization. |
| External PayMongo/GCash | **DEFERRED** — no provider integration or transaction acceptance. |
| Phase 10 | **NOT STARTED** — separate authorization required. |
