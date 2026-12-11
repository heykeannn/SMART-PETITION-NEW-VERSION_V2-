# Phase 1A.1 — Controlled Development Database Reset Report

**Date:** 2026-12-11 (Asia/Manila)  
**Result:** **BLOCKED — no reset or new database was created**  
**Scope:** Safety verification and controlled development-database preparation only

## 1. Executive result

The requested controlled reset was **not executed**.

The active database is documented as `evsu_petition_system`. The existing read-only pre-audit found 64 InnoDB tables and 2,861 rows, including 20 user accounts, five students, 15 employees, five faculty profiles, five paid `manual_or` payment rows, petition/workflow records, audit history, and private evidence/PAOS files. The available provenance does not independently prove that the student, payment, approval, or document records are disposable test data. The prior pre-audit therefore approved **zero institutional deletions**.

This task also could not perform a fresh safety verification because the current execution environment does not contain the configured PHP runtime or MySQL/MariaDB client. The configured `/opt/lampp/bin/php` path is absent here. No database connection, backup, restore, migration, SQL write, file copy, deletion, account change, authentication change, or payment action was performed during this task.

## 2. Database names

| Item | Result |
|---|---|
| Original database | `evsu_petition_system` |
| New development database | **Not created** |
| Proposed target | A newly provisioned, explicitly allowlisted scratch/development database; exact name must be supplied by the authorized DBA at execution time |
| Database selected or modified in this task | None |

The prior read-only audit documented `SELECT DATABASE()` as `evsu_petition_system` during its inspection sessions. That identity was not re-established in the current shell because the database runtime is unavailable.

## 3. Safety verification findings

### 3.1 Record provenance

The prior audit identified:

- 20 users: five student-linked accounts and 15 employee-linked accounts.
- Five students and 15 employees.
- Five faculty profiles.
- Five payment rows, all `manual_or` and `paid`; none had a sandbox/mock provider label.
- 11 petitions, 14 petition groups, 11 group members, seven fee assessments, six group assessments, 18 petition approvals, five PAOS documents, 13 PAOS document versions, and related evidence/document records.
- 15 notifications, 1,489 audit logs, 104 authentication rate-limit rows, and the active schema/migration history.

One group had a test-like text signal, but the audit classified its linked records as **suspected, not confirmed, demo data**. Test-like names, inactive status, or test-like text are insufficient grounds to delete accounts, payments, approvals, receipts, or academic records.

The prior controlled-reset preparation report recorded 123 possible scratch-rehearsal rows, but **zero approved institutional deletions**. That candidate list must not be treated as authorization to delete or copy records into a new target.

### 3.2 Foreign keys and dependencies

The prior inventory found 136 foreign-key constraints and zero orphaned rows. The dependency graph is restrictive: child records include payment audit/workflow rows, payments, fee assessments, PAOS versions, approvals, documents/OCR, group members, petitions, and groups. Audit-log entity references are logical rather than fully enforced, so removing workflow rows would also affect historical traceability even where the database permits it.

A child-first, exact-ID plan exists in the private preparation manifest, but it is a rehearsal plan only. It was not executed here.

### 3.3 Backup and private-file gate

No complete current backup was created or verified in this task.

The documented November 29 backup is an older 38-table/1,065-row recovery point and does not establish a current backup for the 64-table/2,861-row inventory. The prior preparation audit also reported:

- 24 transaction-file quarantine candidates.
- 12 PAOS PDFs unreadable by the audit account because they are owned by UID 65534 with mode 0600.
- One 51-byte petition-document file whose observed hash/size disagreed with the database record.
- No verified current file backup or complete restore rehearsal.

Because the database backup and private-file integrity gates are incomplete, the reset must not proceed.

## 4. Backup locations and verification status

| Artifact | Location/status |
|---|---|
| Historical full backup manifest | `/home/kean/.local/share/evsu/final_backup/EVSU_LINUX_BACKUP_20261129` — documented and previously verified for its older snapshot, not sufficient as the current pre-reset backup |
| Historical external backup target | `/media/kean/HDD/EVSU_LINUX_BACKUP_20261129` — documented location; not accessed in this task |
| Prior cleanup rehearsal manifest | `/home/kean/.local/share/evsu/cleanup_prep_20261209/evsu_cleanup_rehearsal_manifest.json` — prior candidate manifest; not revalidated in this task |
| Prior private file manifest | `/home/kean/.local/share/evsu/evsu_cleanup_prep_file_manifest.json` — prior manifest; not revalidated in this task |
| Configured upload directory | `/home/kean/.local/share/evsu/uploads` — absent in the current filesystem view |
| Configured migration-backup directory | `/home/kean/.local/share/evsu/migration_backups` — absent in the current filesystem view |
| New backup created | **No** |
| Backup verification | **Not available in this environment** |

The historical paths are evidence references, not authorization to overwrite, move, restore, or delete anything.

## 5. Preserved tables and counts

No new database was created, so no preservation copy exists. The following counts are the prior read-only inventory that must be preserved in any future isolated target unless an approved, record-level fixture policy says otherwise:

| Protected area | Prior count |
|---|---:|
| All protected/reference/account/academic tables combined | 2,730 rows |
| Users | 20 |
| Students | 5 |
| Employees | 15 |
| Faculty profiles | 5 |
| Academic proofs | 2 |
| Audit logs | 1,489 |
| Authentication rate limits | 104 |
| Curriculum/reference/configuration tables | Retain all 47 protected tables; exact per-table counts are in the prior pre-audit inventory |
| Schema/migration history | Retain all existing rows and markers |

The employee accounts, roles, profiles, instructor qualifications/rates, departments, programs, subjects, prerequisites, curricula, academic years/semesters, official roster, system settings, schema history, audit history, and other institutional/reference data were not changed.

## 6. Excluded/reset tables and counts

No table was deleted, truncated, copied, or reset. The following are the previously identified **scratch rehearsal candidates only**, not executed deletions:

| Table | Prior rows | Scratch candidates | Executed reset |
|---|---:|---:|---:|
| `group_assessment_workflow_events` | 6 | 6 | 0 |
| `notifications` | 15 | 7 | 0 |
| `paos_document_versions` | 13 | 13 | 0 |
| `payments` | 5 | 5 | 0 |
| `petition_administrative_actions` | 3 | 3 | 0 |
| `petition_document_ocr_claims` | 4 | 4 | 0 |
| `petition_group_members` | 11 | 11 | 0 |
| `petition_prerequisite_evidence` | 2 | 2 | 0 |
| `paos_documents` | 5 | 5 | 0 |
| `petition_approvals` | 18 | 18 | 0 |
| `petition_documents` | 11 | 11 | 0 |
| `fee_assessments` | 7 | 7 | 0 |
| `group_assessments` | 6 | 6 | 0 |
| `petitions` | 11 | 11 | 0 |
| `petition_groups` | 14 | 14 | 0 |
| **Total** | **131** | **123** | **0** |

Student accounts/profiles/enrollments, academic proofs, payment history, audit logs, and institutional/reference tables were not approved as deletion candidates. A future clean development database should preferably be seeded with approved employee/reference fixtures and no student/workflow transactions, rather than being produced by deleting unproven rows from the original database.

## 7. Verification results

| Required check | Result |
|---|---|
| Employee accounts remain available/functionally tested | **Not run** — runtime unavailable; no account was changed |
| Employee roles and permissions unchanged | **Not run fresh**; prior inventory preserved them and no write occurred |
| Academic configurations intact | **Not run fresh**; no write occurred |
| No old student transactions in clean database | **Not applicable** — no clean database exists |
| Foreign-key integrity | **Not run fresh**; prior inventory reported 136 constraints and zero orphans |
| Original database intact | **No writes were executed in this task**; current environment could not independently reconnect |
| Live payment integration disabled | **No payment/provider action occurred**; prior reports document PayMongo disabled by default |
| New database ready for accountless development | **No** — provisioning and acceptance checks remain pending |

## 8. Remaining compatibility and operational issues

1. The current schema contains real-looking and financially significant records whose test-only provenance is not independently verified.
2. The documented active database has 64 tables and migration/schema drift; the older verified backup has only 38 tables and schema version 19.
3. A current database dump and a separately verified private-file backup are still required.
4. PAOS file permissions prevent complete file verification by the current audit account.
5. One petition-document hash/size mismatch requires an authorized records-owner decision.
6. A new target must be provisioned with a separate database identity and credentials; it must not reuse the original database account or name accidentally.
7. Employee authentication and role regression tests must run only against the isolated target after provisioning.
8. Live payments must remain disabled; any payment test target must use synthetic data and explicit provider-test guards.

## 9. Safest next steps

1. Obtain written authorization identifying whether the existing database is institutional, test, or mixed, and approve the exact handling of the five paid payment records and related receipts/PAOS files.
2. Run the required preflight from an authorized DBA environment with the PHP/MariaDB runtime available. Confirm `SELECT DATABASE()`, server identity, grants, all table counts, all foreign keys, triggers, migration markers, and protected-record fingerprints.
3. Create a new owner-only current logical backup of the original database and a separate private-upload/document backup. Verify checksums, restore the dump into a newly named scratch database, and compare structure, counts, constraints, and file manifests.
4. Provision a fresh development database from the verified schema or isolated restore, using an exact allowlist and a restricted target-only runtime account.
5. Seed or retain only approved employee/reference data. Do not use deletion or disabled foreign keys as a substitute for a clean fixture database.
6. Run employee authentication, role/permission, academic-configuration, FK-integrity, no-student-transaction, and payment-disabled acceptance tests against the new target.
7. Record the target name, dump checksum, schema marker set, row counts, file-manifest result, and test evidence in a follow-up report.

## 10. Phase 1B readiness assessment

**Not ready.** The accountless redesign should not be implemented against the original database or an unverified copy. Phase 1B can begin only after an isolated development database passes the backup/restore, permissions, schema, employee-authentication, FK-integrity, clean-student-state, private-file, and payment-disabled acceptance gates.

The original database remains intact. No source code, authentication logic, migrations, production data, employee account, student account, payment, or document was modified by this task.
