# Phase 5.2 — Migration 024 Readiness and Academic Verification Workflow

**Result: ISOLATED READINESS PASS; ACTIVE DATABASE UNCHANGED.** Migration 024 was validated against a fresh restore of the active database. It was not run on the active schema. The academic evidence workflow was implemented and exercised on the isolated clone. Production use remains gated on migration authorization and approval of the academic verifier role and standing policy.

## 1. Active database and backup

The XAMPP runtime reported database `evsu_petition_system`, MariaDB `10.11.19`, schema version `23`, and `academic_foundation_schema_ready() = false`. The verifier role allowlist is empty. A final read-only check after testing confirmed the same values. No active database migration, row update, or environment change was made.

A fresh SQL dump was stored outside the web root at:

`/home/kean/.local/share/evsu-db-backups/evsu_petition_system_phase52_20261129_221911.sql`

SHA-256: `506dac60f344f5d629c74da1ba526f71be09bdffa4eb5fc5955dfd309af7546d`. `sha256sum -c` returned **OK**. The backup file is mode `0600`; its containing directory is mode `0700`. A full restore into a separately initialized MariaDB instance completed successfully. The active schema has zero routines, triggers, and scheduled events. The first dump attempt requested events and was denied by the application account; the successful dump omitted optional routines/events flags, and the local XAMPP socket check confirmed there are no such objects in this schema.

## 2. Migration 024 validation

[Migration 024](../assets/database/migrations/024_student_academic_foundation.sql) was applied only to the restored disposable clone, using XAMPP MariaDB 10.11.19. The proposal remains additive and does not backfill inferred academic facts. It now also adds `academic_proofs.evidence_purpose` and `student_academic_profiles.admission_evidence_proof_id`, needed to distinguish admission/curriculum evidence from Fourth Year Standing evidence and retain the verified admission proof association. This is part of the still-unapplied Migration 024 proposal; it does not introduce a new migration number.

The hash harness captured all 42 original tables and 1,403 rows before migration. After migration, all 42 original table hashes matched using primary-key ordering and normalized full-row values; NULLs remain distinct. For `schema_versions`, the expected new version-24 metadata row was excluded from the prior-row comparison and explicitly checked. No old schema-version row changed. For tables receiving new columns, the full original column set was compared and the new defaults/schema separately checked.

Isolated post-migration checks passed:

- Schema version 24 is present.
- All 12 admission/assignment/standing profile fields exist, with existing review-status defaults set to `UNVERIFIED`.
- Evidence purpose column and admission-proof foreign key exist.
- Cohort table, uniqueness/program indexes, and both foreign keys exist.
- The curriculum/program composite key exists.
- Summer and Midyear are present in target and actual-term enums.
- `academic_foundation_schema_ready()` passes on the migrated test clone.
- Full-row preservation comparison: **42/42 tables match; zero unexplained row-hash differences**.

The repeatable comparison harness is [phase52_migration024_fullrow_restore.php](../tests/phase52_migration024_fullrow_restore.php). Migration 023 was not rerun.

## 3. Academic evidence workflow implemented

[app/academic_evidence.php](../app/academic_evidence.php) reuses `academic_proofs` and `academic_proof_verifications`:

- Authenticated students can upload PDF, JPG, or PNG evidence up to 5 MB. Files use the existing private upload directory validation, are stored outside the web root, and are recorded with a SHA-256 digest and `pending` status.
- Evidence purpose is recorded as admission cohort, curriculum assignment, Fourth Year Standing, subject record, or other.
- The reviewer route permits only roles explicitly listed in `ACADEMIC_FOUNDATION_VERIFIER_ROLES`. An empty allowlist denies access. Review decisions accept only pending evidence, require remarks, write a manual verification row, update the proof state, and add an audit event in the same transaction.
- Rejected and pending proofs cannot verify a student assignment or standing. Assignment requires a verified student-owned admission/cohort or curriculum-assignment proof. Fourth Year Standing requires a verified student-owned proof categorized for that requirement.
- Existing transactional cohort, assignment, and standing services remain the write path. Assignment decisions link the evidence proof and record verifier, source, date, and audit event.

[student/student_settings.php](../student/student_settings.php) and [app/student_account_view.php](../app/student_account_view.php) show the assigned curriculum, admission year, assignment status, standing status, target period, and submitted evidence statuses. Verified assignment and standing fields are read-only to students; students may still edit their target petition period and editable year-level preference. Upload and review forms are unavailable until schema 24 is installed.

[employee/academic_verification.php](../employee/academic_verification.php) provides evidence review, cohort mapping, student assignment, and standing decision forms. [employee/academic_evidence_file.php](../employee/academic_evidence_file.php) serves evidence only after role authorization. Both are CSRF-protected through the existing bootstrap. No verifier role was added to `.env` or assigned in application configuration.

## 4. Roles and policy decisions

The active database contains employee roles `department_head`, `faculty`, `superadmin`, `accounting`, `campus_director`, `vpaa`, and `university_president`; it has no Registrar or Academic Records Officer role. No role currently has academic verification authority in the configuration.

For program-level curriculum/cohort review, `department_head` is the closest existing academic role, with `vpaa` as a plausible oversight role. Admission-year and standing evidence are official academic-record determinations; the preferred authority should be a university-approved Registrar/Academic Records Officer if one exists. The institution must identify and approve the responsible role(s) before setting the allowlist. No role was assigned by this change.

The university must also approve the evidence standards for admission cohort and the precise criteria for Fourth Year Standing. The workflow records an authorized reviewer’s decision but does not invent those rules. Until policy and role approval, the current activation gate continues to block unsupported Fourth Year Standing.

## 5. Isolated test results

All writes below ran on the fresh restored clone on a loopback-only XAMPP MariaDB instance. Transactional fixtures were rolled back; the multipart upload probe removed its temporary proof row and file.

- Multipart PDF upload returned pending status, recorded the selected purpose, and stored the file outside the document root.
- Pending evidence prevented assignment verification.
- Verified admission evidence enabled a matching cohort/curriculum assignment; the proof association and verifier audit were recorded.
- Verified Fourth Year Standing evidence enabled the handler decision. Rejected evidence remained rejected.
- Student-account review attempts were denied; reviewer actions were audited.
- The existing Phase 5.1 suite passed Summer-to-Midyear term separation, earlier-year targeting, assignment and program matching, editable-year tampering, activation protections, unauthenticated review rejection, and rollback preservation.
- The ordinary prerequisite/CACR suite passed verified-pass, failed, INC, missing, pending evidence, unresolved requirement, CACR complete/missing, inactive curriculum, direct eligibility, and program mismatch cases. Its plain prerequisite fixture excludes the pre-existing extracted review items so those policy blockers are independently tested.
- Existing student, petition, curriculum, and subject counts were unchanged after transactional tests. Migration-level full-row hash preservation passed as above.
- XAMPP PHP 8.3.37 syntax checks passed for all changed application and test PHP files.

Test files: [test_phase52_academic_verification.php](../tests/test_phase52_academic_verification.php), [test_phase5_1_academic_foundation.php](../tests/test_phase5_1_academic_foundation.php), and [test_student_curriculum_eligibility.php](../tests/test_student_curriculum_eligibility.php).

## 6. Production blockers and authorization gate

Migration readiness passed on the isolated backup restore, but production activation is **not ready to proceed without the remaining decisions**:

1. Separate authorization to apply Migration 024 to active schema version 23.
2. University approval of the academic verifier role(s), followed by an explicit `ACADEMIC_FOUNDATION_VERIFIER_ROLES` configuration change.
3. University-approved admission cohort evidence rules and Fourth Year Standing criteria.
4. After migration and role approval, browser verification of student upload and staff review through authenticated accounts; the live workflow is intentionally unavailable while schema 24 is absent and the verifier allowlist is empty.

No BSIT curriculum was activated. No student or petition records were changed. No Accounting, PAOS, payment, or employee approval workflow was modified. The active schema remains version 23 and the feature foundation check remains false.

## 7. Authorized production migration — 2026-11-30

**Result: Migration 024 applied; data preservation PASS; academic verifier remains unconfigured.** This section supersedes the prior statement that the active schema was still version 23. Migration 023 was not rerun, no student evidence was verified, and BSIT curriculum 1 was not activated.

### Pre-migration protection and incident review

- Through the actual XAMPP socket `/opt/lampp/var/mysql/mysql.sock`, the active database was `evsu_petition_system`, MariaDB `10.11.19-MariaDB`, at schema version 23. The active server responded to `mariadb-admin ping`.
- `mariadb-check --check evsu_petition_system` reported **OK for all 42 pre-migration tables**. InnoDB transaction count was zero after the write hold was acquired.
- A fresh dump including routines, events, and triggers was stored outside the web root at `/home/kean/.local/share/evsu-db-backups/evsu_petition_system_phase52_authorized_20261130.sql`. The directory is mode `0700`; the dump is mode `0600`. Size: 172,636 bytes. SHA-256: `fa2582b92132312725142d4e64f48354c44723e1c536bf332d0e5c7805a6d3a9`; checksum verification returned **OK**.
- The active schema contained **0 routines, 0 triggers, and 0 scheduled events**. The dump enabled all three object classes and therefore did not omit any existing objects.
- The dump was restored successfully into a newly initialized isolated MariaDB 10.11.19 instance using `--no-defaults`, its own `/tmp/phase52_authorized_restore_data` datadir, `/tmp/phase52_authorized_restore.sock` socket, and `/tmp/phase52_authorized_restore.pid` PID file. The dump does not include a database-creation directive; the first import attempt correctly failed with “No database selected.” Creating the target database in the isolated instance and repeating the import completed successfully at schema version 23. No active database operation was involved in that restore.
- The earlier isolated initialization incident was an attempt that inherited XAMPP defaults and then failed because InnoDB could not open the active `ibdata1` for writing; MariaDB aborted initialization with InnoDB unavailable. The current server and all active tables are healthy by server ping and post-migration `mariadb-check`. The protected XAMPP error log itself remained unreadable to the inspection account, so the earlier failure is corroborated by the recorded command output and current integrity checks, but not by a direct log review.
- Before comparing and migrating, the active global `read_only` setting was temporarily enabled. The active XAMPP application account has only SELECT/INSERT/UPDATE/DELETE privileges, so this blocked application writes. `FLUSH TABLES WITH READ LOCK` drained writes for the comparison; no InnoDB transactions remained. The table lock was released only for DDL while global `read_only` remained enabled. The prior global setting (`OFF`) was restored after verification.

### Preservation comparison and migration outcome

- Active and restored-backup sessions both used UTC. The comparison ordered each table by its primary key (and canonical row values when no primary key existed), retained NULL distinctions and column precision, and SHA-256 hashed every full row across all columns.
- **Before migration: 42/42 tables and 1,403 rows matched exactly** between active and isolated restore. No preservation difference was found.
- Only [Migration 024](../assets/database/migrations/024_student_academic_foundation.sql) was applied to the active database. It completed and recorded schema version 24. Migration 023 was not rerun.
- **After migration: all 42 original table hashes matched** on their original columns; 1,403 prior rows were preserved. This explicitly covers students, petitions, petition groups, subjects, curriculums, subject prerequisites, and all other pre-existing tables. The only expected row addition was schema version 24. New columns are additive and default to unverified/neutral states; no academic facts were inferred or backfilled.
- The first deployment guard run returned a false structural failure because it asserted that the new cohort table had exactly three total indexes. MariaDB/InnoDB also created two supporting indexes for the table’s foreign keys, so the actual table has five indexes. Read-only inspection confirmed all three required named indexes (`PRIMARY`, `uq_curriculum_applicable_cohort`, `idx_applicable_cohort_program_year`) plus the two valid FK-support indexes. The guard assertion was corrected to check required named indexes rather than an exact total. This was a verification-script expectation error, not a missing migration object or data-preservation failure.
- Active schema checks confirmed the two cohort foreign keys, four student profile foreign keys, all 12 cohort/standing/evidence fields, admission evidence-purpose field, unverified defaults, composite curriculum/program key, and Summer/Midyear enum values. The active `mariadb-check` again reported **OK for every table**, including the new cohort table.

### Runtime status and regression tests

Read-only checks using `/opt/lampp/bin/php` against the actual XAMPP connection returned:

- Database/schema: `evsu_petition_system`, MariaDB 10.11.19, schema version **24**.
- `academic_foundation_schema_ready()`: **true**.
- Curriculum document import schema ready: **true**; `importEnabled()`: **true** (the existing `.env` flag was already enabled and was not changed in this deployment).
- BSIT curriculum ID 1: `is_active=0`.
- `ACADEMIC_FOUNDATION_VERIFIER_ROLES`: **empty / no verifier role configured**. No academic verification authority was enabled.
- Global `read_only`: restored to its original `OFF` value.

XAMPP PHP syntax checks passed for the academic foundation, evidence workflow, student settings/auth/registration, petition eligibility handler, and all three regression suites. The suites ran against the isolated migrated restore on loopback port 13317 only; their transactional fixture writes rolled back:

- `test_phase52_academic_verification.php`: **PASS** — verified/pending/rejected evidence handling, audit decisions, authorization rejection, rollback preservation.
- `test_phase5_1_academic_foundation.php`: **PASS** — verified cohort assignment, editable-year tampering protection, standing gates, Summer/Midyear distinction, earlier-year targets, enrollment/window checks, direct-submission guards, rollback preservation.
- `test_student_curriculum_eligibility.php`: **PASS** — ordinary prerequisite and CACR pass/fail/INC/missing/pending cases, standing and inactive-curriculum gates, program mismatch, and server-side protection.

### Remaining academic policy gate

The schema and backend capability are ready, but no university-approved academic verifier role has been assigned and the Fourth Year Standing evidence/criteria policy remains unapproved. `ACADEMIC_FOUNDATION_VERIFIER_ROLES` is deliberately empty, so students cannot submit evidence for academic verification and staff cannot make verification decisions until the institution approves the responsible role(s) and criteria. The migration does **not** activate curriculum 1, configure a verifier, verify evidence, or change student/petition records. After institutional policy approval, configure only the approved verifier role(s), then complete the documented manual academic review and curriculum activation workflow.
