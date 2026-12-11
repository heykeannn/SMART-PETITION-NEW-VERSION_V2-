# PAOS Migration 025 Readiness Report

**Project:** Smart Petitioned Subject Management System EVSU  
**Audit date:** 2026-11-30  
**Scope:** Migration 025 safety, protected backup, isolated migration/constraint checks, PHP/PDF validation, workflow checks, and Group 21 integrity.  
**Final migration readiness:** **NOT READY — STOP BEFORE ACTIVE DATABASE MIGRATION**

## Executive result

The native Linux Mint/XAMPP runtime is reachable. PHP 8.3.37 and MariaDB 10.11.19 were used. The active `evsu_petition_system` database reports schema version 24. A fresh protected dump was restored to uniquely named disposable databases. The original Migration 025 failed in the first restore because it dropped the only index supporting the PAOS assessment foreign key. Migration 025 was repaired with a replacement non-unique index and database-level uniqueness for the two allowed Accounting revision types. The final source applied successfully to another fresh restore and its acceptance/rejection cases behaved as intended.

No migration was applied to the active database. It remains at version 24. PHP syntax checks, the synthetic PDF render, and the existing isolated approval test passed. A full Department Head-to-President workflow with PAOS regeneration, actual accounting publication/payment, role-scoped PDF viewing/downloading, and final PAOS inspection was **not** completed. Therefore deployment readiness remains **NOT READY**.

## Runtime, backup, and database evidence

| Check | Result |
|---|---|
| OS / runtime | Linux Mint 22.3; `/opt/lampp/bin/php` is PHP 8.3.37. MariaDB is 10.11.19 on the confirmed local installation. The XAMPP status checker’s MySQL-stopped indication was not used as the service-state source. No restart or reinstall was attempted. |
| Active database | Read-only query returned `evsu_petition_system`, MariaDB 10.11.19, schema version 24. Migration 025 remains unapplied. |
| Active PAOS baseline | 1 PAOS document, 1 PAOS version, 9 approval rows. Active indexes still include `uq_paos_stage` and `uq_paos_assessment`; the latter currently supports `fk_paos_version_assessment`. |
| Protected backup | `/tmp/paos025-backup-HZQq3N6X/evsu_petition_system.sql`; `mysqldump --single-transaction --routines --triggers --events --hex-blob` completed. Mode **0600**, size **177,380 bytes**, SHA-256 `500db60df0444211ec41b4cc33becac419b91bb1966de626f46eb44dcdb4c2bc`. The dump was successfully restored into new test databases. |
| PHP syntax | **PASS** — `/opt/lampp/bin/php -l` passed for [app/group_accounting.php](../app/group_accounting.php), [app/petitions.php](../app/petitions.php), [app/paos.php](../app/paos.php), and [app/paos_pdf.php](../app/paos_pdf.php). |
| Synthetic PDF | **PASS** — [test_paos_pdf.php](../test_paos_pdf.php) produced a `%PDF-` file, 139,804 bytes, SHA-256 `9596409d68c97c85723deba2a2f787b9592b47404ce1108c2a1422f628c6f0bb`, in a new private temporary directory. This exercises rendering only, not registry publication or endpoint authorization. |

### Disposable databases retained

No pre-existing database was overwritten or deleted. The new databases and their purposes are:

- `evsu_petition_system_paos025_test_20261130_a1b2` — restored backup; running the original migration reproduced its foreign-key failure. The failed `ALTER TABLE` left the original keys/check in place and schema version 24.
- `evsu_petition_system_paos025_test_20261130_c3d4` — fresh restore with the first targeted index repair; Migration 025 applied and the approval workflow transaction test ran/rolled back.
- `evsu_petition_system_paos025_test_20261130_e5f6` — fresh restore with the final migration; synthetic constraint probes were added here. It intentionally contains test-only PAOS records/revisions for group 13 and must not be treated as an unmodified backup.

## Migration safety review and repair

### Verified defect: dropping the assessment index broke the foreign key

The active table had `uq_paos_assessment(group_assessment_id)` but no separate non-unique index on that column. `fk_paos_version_assessment` references `group_assessments(group_assessment_id)`. Applying the original migration to `..._a1b2` failed with MariaDB error 1025 / errno 150 (“Foreign key constraint is incorrectly formed”) while dropping `uq_paos_assessment`.

The migration now first adds `idx_paos_version_assessment(group_assessment_id)`, then removes the old unique key. The final migration applied successfully on the fresh `..._e5f6` restore. The same supporting non-unique index was added to the fresh-install definition in [current_schema.sql](../assets/database/schema/current_schema.sql).

### Revision and constraint behavior

Migration 025 now:

- Allows the stage-2 Accounting assessment preview and a later stage-2 approval revision to reference the same published assessment.
- Retains `uq_paos_version(paos_id,version_no)`, `uq_paos_approval(approval_id)`, `uq_paos_file(file_key)`, all four PAOS foreign keys, the snapshot/stage checks, and the source check.
- Adds generated-column unique keys: one assessment-preview revision per document/assessment and one approval revision per document/workflow stage. This replaces the blanket unique-per-stage rule while preventing duplicate previews and duplicate approval stages.
- Allows stage 2 only when an assessment reference exists; non-stage-2 versions require an approval reference and prohibit an assessment reference.

On the final isolated schema:

| Probe | Result |
|---|---|
| Migration execution / version ledger | **PASS** — MariaDB 10.11.19 applied Migration 025; test schema version became 25. |
| Accounting preview + approval revision coexist | **PASS** — two stage-2 versions referencing the same assessment were accepted, one without an approval reference and one with the approved Accounting reference. |
| Duplicate assessment preview | **BLOCKED** — error 1062 on `uq_paos_assessment_preview`. |
| Duplicate approval reference | **BLOCKED** — error 1062 on `uq_paos_approval`. |
| Duplicate approval revision for the same stage | **BLOCKED** — error 1062 on `uq_paos_approval_stage`. |
| Invalid stage/source pairing | **BLOCKED** — error 4025 on `chk_paos_source`. |
| Foreign keys | **PASS** — all four PAOS version foreign keys remained present after the final migration. The replacement assessment index was visible. |
| Unique version numbers | **PRESERVED** — `uq_paos_version(paos_id,version_no)` remained present after migration. |

### Preservation and rerun risks

The backup restore began with 1 PAOS document, 1 version, and 9 approvals. Before adding synthetic probe data, the migrated clone retained the same counts and matching SHA-256 metadata fingerprints for the PAOS document/control-number fields and Group 21 revision snapshot/file metadata. Migration 025 contains no update/delete of PAOS records and does not reset control numbers; only its schema-version insert adds version 25. The active database’s corresponding fingerprints and counts remained unchanged.

The migration is a one-time, non-idempotent DDL upgrade: rerunning it after success will fail because the old indexes/constraint are gone and the replacement objects exist. The ALTER and schema-version insert are separate statements, so an unexpected failure after DDL but before ledger insertion needs an operator recovery procedure. Before production deployment, the migration runner/maintenance procedure must confirm the active version is exactly 24, verify a tested backup, and define recovery for a partial ledger update. The generated-column/index syntax was exercised on MariaDB 10.11.19; compatibility with other MariaDB versions is not claimed.

The active tables and legacy stage-2 approvals were not modified. This audit did not classify historical stage-2 approval intent or change any approval records.

## Workflow verification

The existing [test_approval_remarks_workflow.php](../tests/test_approval_remarks_workflow.php) was run against `..._c3d4`, not the active database. It passed its available fixture checks, including active role actors, out-of-sequence President denial, unpaid-stage denial, paid queue visibility, VPAA approval, President final approval, rejection-reason validation, and workflow counters. The test reported its fixture transaction rolled back; post-run checks found no `TEST-G-*` groups or `TEST-OR-*` payment rows in that clone.

This fixture does **not** exercise the complete PAOS lifecycle. It pre-seeds earlier approval rows and tests VPAA/President behavior; it does not perform live Department Head approval/PAOS creation, Accounting assessment publication, stage-2 approval/PAOS revision through the application, or all role-specific document endpoints.

| Requirement | Classification / result |
|---|---|
| Department Head approval and initial PAOS generation | **NOT VERIFIED** in an end-to-end test. Source path was reviewed; no isolated workflow event generated this revision. |
| Accounting assessment formula and published amounts | **NOT VERIFIED** at runtime. The source reads existing Accounting assessment records; no assessment was published in the workflow test. No formula or charge was invented. |
| Payment verification alone does not approve | **SOURCE VERIFIED; runtime scenario NOT VERIFIED**. Payment insertion was not used to invoke a stage-2 Accounting decision in this test. The payment service records payment; stage approval is a separate authenticated call in source. |
| Incomplete payment blocks Accounting approval | **NOT VERIFIED at stage 2**. The existing fixture confirmed an unpaid later-stage approval is blocked, but it does not constitute this required stage-2 scenario. |
| Accounting approval creates revision, populates employee, and forwards to Campus Director | **NOT VERIFIED through application workflow**. Schema-level co-existence and approval-reference uniqueness passed. |
| Campus Director → VPAA → President forwarding | **PARTIALLY VERIFIED** — existing isolated fixture exercised VPAA and President queue/decision behavior; Campus Director transition and PAOS updates were not exercised. |
| Duplicate and unauthorized approval | **PARTIALLY VERIFIED** — out-of-sequence role denial passed; migration constraint duplicates were rejected. A full five-role duplicate/concurrency test was not run. |
| Final PAOS, control-number continuity, role-scoped view/download | **NOT VERIFIED end-to-end**. Group 21’s existing document was checked directly with the application’s registered-path/SHA-256 verifier (below). No approval-role endpoint sessions were simulated. |

## Group 21 current document status

The active database and storage file were checked read-only using `paos_version_file()` (the application’s existing safe-path and SHA-256 verifier). Group 21 currently has revision 1 under control number `EVSU-PAOS-2026-000001`; the registered file is present and readable, is 139,803 bytes, and its recalculated SHA-256 matches the stored hash: `005c365c4d03433f33d0aaabc4b05fa8032778322f5a2d7d2a932b250002828d`. The earlier “unavailable or failed integrity check” condition is **not currently reproduced** by this direct verifier. This check does not test authenticated HTTP view/download for every role.

## Files changed in this preflight

- [assets/database/migrations/025_paos_accounting_approval_revisions.sql](../assets/database/migrations/025_paos_accounting_approval_revisions.sql) — added the FK-supporting index and database uniqueness for assessment preview and approval revisions.
- [assets/database/schema/current_schema.sql](../assets/database/schema/current_schema.sql) — aligned fresh-install indexes/generated constraints with the repaired migration.
- [docs/PAOS_MIGRATION_025_READINESS_REPORT.md](./PAOS_MIGRATION_025_READINESS_REPORT.md) — this report.

No application source, active database records, credentials, or UI were changed by this preflight. No migration was run against `evsu_petition_system`.

## Remaining blockers and next steps

1. Build/run an isolated full-workflow fixture that invokes the actual Department Head, Accounting, Campus Director, VPAA, and President services in sequence, including instructor assignment, published assessment, payment verification without approval, incomplete payment, explicit Accounting approval, automatic forwarding, PAOS revisions, and finalization.
2. Exercise generation failure/recovery and role-scoped PAOS view/download/checksum validation on isolated storage. Confirm the approved revision is visible to each authorized employee before the decision.
3. Inspect the migration runner’s handling of an interrupted DDL-success/ledger-failure condition and document an operator recovery process. Confirm backup verification/restore procedures and active schema version 24 immediately before the eventual deployment.
4. Reconcile the repository schema-version seed history (which includes 25 but omits 23 and 24 despite migration files) with the project’s migration ledger policy. This is not evidence of the active database state, which was directly observed as version 24.

**Decision: NOT READY.** The corrected migration itself applied successfully and its schema/constraint probes passed on MariaDB 10.11.19. The required complete PAOS approval lifecycle, payment scenarios, endpoint authorization, and failure recovery have not all been exercised. Stop here; do not apply Migration 025 to the active database.
