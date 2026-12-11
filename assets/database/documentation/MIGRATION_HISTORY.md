# Migration history

This table records the reviewed migration set after the 2026-11-26 database
reorganization. Filenames were changed for clarity; migration numbers and SQL
contents were preserved or explicitly disambiguated.

**Status meanings**

- **Applied (recorded)** — a matching row exists in the active
  `evsu_petition_system.schema_versions` table.
- **Unverified** — the active database has no reliable version record for the
  file. The change may be present through a fresh schema or a manual run, but
  that has not been proven.
- **Pending authorization** — a reviewed migration file is present, but no
  ledger row exists and the change must not be applied without explicit
  production authorization and a verified backup.
- **Pending DDL access** — the requested additive migration has been reviewed
  and tested in isolation, but the active database account cannot create the
  required schema objects.

The active database was not modified during the 2026-11-26 migration reorganization.

Continuation verified 2026-12-02 against `evsu_petition_system` (schema version
31). A fresh mode-0600 backup was restored to isolated schemas before migrations
025, 026, 030, and 031 were deployed. Migrations 027 and 028 remain absent and
were not marked applied. See
`docs/CURRICULUM_REMOVAL_BACKEND_COMPLETION_REPORT.md` for backup hashes,
restore evidence, row counts, and runtime acceptance limits.

| ID | Filename | Purpose | Affected tables | Dependencies | Status | Evidence |
| --- | --- | --- | --- | --- | --- | --- |
| 002 | `002_phase3_faculty_management.sql` | Adds the faculty role and `faculty_profiles`; records version 2. | `users`, `faculty_profiles`, `schema_versions` | Canonical users/employees; backup first. | Applied (recorded) | Version 2 present. |
| 003 | `003_schema_reconciliation.sql` | Adds `users.must_change_password`; runner records version 3. | `users` | Canonical schema at version 2. | Unverified | No version 3 row. The column exists in the active database, but the current schema also defines it. |
| 004 | `004_individual_petition_management.sql` | Sets minimum-petitioner defaults to 1. | `subject_offerings`, `petition_groups` | Canonical tables. | Unverified | This file writes no version row by design. `petition_groups.min_petitioners` default is 1 in the active database. |
| 005 | `005_student_account_registration.sql` | Extends `student_otps` for pre-account registration challenges. | `student_otps` | Canonical `student_otps`; before 006b. | Unverified | This file writes no version row by design. `email` and `purpose` columns exist. |
| 006a | `006a_academic_subject_catalog.sql` | Seeds terms, BSIT subjects, offerings, enrollments; deactivates DEMO rows. | `subjects`, `semesters`, `subject_programs`, `subject_offerings`, `student_term_enrollments` | BSIT or DEMO-BSIT program, students, departments. | Unverified | This file writes no version row by design. |
| 006b | `006b_student_password_recovery.sql` | Adds `password_reset` to the OTP purpose enum. | `student_otps` | `005_student_account_registration.sql`. | Unverified | This file writes no version row by design. The active enum includes `password_reset`. |
| 007 | `007_petition_group_fee_assessments.sql` | Original group-assessment/assignment additions. | `petition_groups`, `group_assessments`, `fee_assessments` | `faculty_profiles`, `employees`, `fee_assessments`. | Unverified | This file writes no version row. It overlaps with 008. |
| 008 | `008_petition_group_assessment_repair.sql` | Idempotent additive repair for the group-assessment gap. | `petition_groups`, `group_assessments`, `fee_assessments`, `schema_versions` | MariaDB 10.4+; same tables as 007. | Applied (recorded) | Version 8 present. |
| 009 | `009_official_student_roster.sql` | Creates the optional official registration roster. | `official_student_roster`, `schema_versions` | None. | Unverified | No version 9 row; the table is absent from the active database. |
| 010 | `010_system_configuration_settings.sql` | Creates `system_settings` and seeds `require_evsu_email=1`. | `system_settings`, `schema_versions` | `users` foreign key. | Applied (recorded) | Version 10 present. |
| 011 | `011_superadmin_role_permissions.sql` | Renames `system_admin` to `superadmin`; retains a backup table. | `role_migration_011_backup`, `users`, `petition_approvals`, `schema_versions` | Canonical users/approvals. | Applied (recorded) | Version 11 present; `role_migration_011_backup` exists. |
| 012 | `012_admin_cancellation_notifications.sql` | Adds cancellation records, notifications, audit details, and final approval enum. | `audit_logs`, `petition_administrative_actions`, `notifications`, `petition_approvals`, `schema_versions` | Users, groups, petitions; manual precondition review. | Applied (recorded) | Version 12 present. |
| 013 | `013_academic_program_management.sql` | Adds program metadata and seeds the department/program catalog. | `programs`, `departments`, `schema_versions` | Departments, programs, students, subject programs. | Applied (recorded) | Version 13 present. |
| 014 | `014_student_middle_name_support.sql` | Adds `students.middle_name`. | `students`, `schema_versions` | Canonical `students`. | Unverified | No version 14 row; the column is absent from the active database. |
| 015 | `015_faculty_subject_assignments.sql` | Adds `faculty_subjects` and seeds demo faculty accounts/profiles. | `faculty_subjects`, `users`, `employees`, `faculty_profiles`, `schema_versions` | `faculty_profiles`, `subjects`, department 1. | Applied (recorded) | Version 15 present. Contains demo credential hashes; review before production use. |
| 016 | `016_accounting_instructor_rates.sql` | Makes `hourly_rate` nullable and renames the demo department. | `faculty_profiles`, `departments`, `schema_versions` | Faculty profiles, department 1. | Applied (recorded) | Version 16 present. |
| 017 | `017_paos_document_registry.sql` | Creates the PAOS document/version registry. | `paos_documents`, `paos_document_versions` | Groups, petitions, approvals, users, assessments. | Applied (recorded) | Version 17 present; both tables exist. |
| 018 | `018_student_soft_delete.sql` | Adds soft-deletion fields to students. | `students` | Canonical `students`. | Unverified | No version 18 row; `is_deleted` and `deleted_at` exist in the active database. |
| 019 | `019_academic_curriculum_prerequisite_foundation.sql` | Creates the normalized curriculum, prerequisite, student-record, and academic-proof foundation. | `curriculums`, `curriculum_subjects`, `subject_prerequisites`, `student_academic_profiles`, `student_subject_records`, `academic_proofs`, `academic_proof_records`, `academic_proof_verifications` | Programs, subjects, students, employees. | Applied (recorded) | Version 19 present. |
| 020 | `020_prerequisite_verification_status.sql` | Adds curriculum-specific prerequisite verification state. | `curriculum_subjects` | 019. | Applied (recorded) | Version 20 present. |
| 021 | `021_curriculum_subject_identity_variants.sql` | Adds curriculum-specific subject identity definitions. | `curriculum_subject_definitions` | 019, 020. | Applied (recorded) | Version 21 present. |
| 022 | `022_bsit_curriculum_version_capacity.sql` | Widens `curriculums.curriculum_version` to `VARCHAR(100)`. | `curriculums` | 019, 020, 021. | Applied (recorded) | Version 22 present. |
| 023 | `023_curriculum_document_import_provenance.sql` | Adds document-review fields and provenance tables for DOCX/PDF curriculum imports. | `curriculum_subjects`, `curriculum_subject_requirements`, `curriculum_document_imports`, `curriculum_academic_notes` | 019, 021, employees, programs, users. | Applied (recorded) | Version 23 present. File is currently untracked by Git. |
| 024 | `024_student_academic_foundation.sql` | Adds verified curriculum assignment, admission cohort, and fourth-year standing fields. | `student_academic_profiles`, `semesters`, `academic_proofs`, `curriculums`, `curriculum_applicable_cohorts` | 019, 020, 022; 023 recommended first. | Applied (recorded) | Version 24 present. File is currently untracked by Git. |
| 025 | `025_paos_accounting_approval_revisions.sql` | Permits append-only PAOS revisions for Accounting approval. | `paos_document_versions` | 017; verified backup. | Applied (recorded) | Version 25 present; isolated restore and PAOS revision regression passed. |
| 026 | `026_accounting_paos_subject_formula.sql` | Persists the legacy formula snapshot fields retained for historical compatibility. | `group_assessments` | 007/008; applied after 025; verified backup. | Applied (recorded) | Version 26 present; historical assessment rows/fingerprints preserved. New calculations use standalone subject units through migration 030. |
| 027 | `027_optional_petition_declared_grade.sql` | Allows reasons that do not assert a previously failed target subject to store no declared grade. Existing values are preserved. | `petitions`, `schema_versions` | Current petitions table; review pending migration order and verify backup. | Pending authorization | No version 27 row. Required before submitting no-grade petition reasons. |
| 028 | `028_curriculum_academic_note_applicability.sql` | Adds reviewed scope and exact subject mappings for curriculum-level academic notes. | `curriculum_academic_notes`, `curriculum_subjects`, `curriculum_academic_note_subjects`, `schema_versions` | 023; verified backup. | Pending authorization | No version 28 row; active database not modified by this migration. |
| 029 | `029_program_subject_prerequisite_management.sql` | Adds program-scoped prerequisite review states and subject-ID edges for existing global subjects without curriculum placements. | `program_subject_prerequisite_reviews`, `program_subject_prerequisite_edges`, `schema_versions` | Existing `programs` and `subjects`; verified backup. | Applied (recorded) | Version 29 and both tables are present; pending/proposed states were retained in the standalone reconciliation. |
| 030 | `030_standalone_program_subject_identities.sql` | Adds exact standalone subject identities, offering/prerequisite/requirement mappings, and optional standalone links for petition and assessment records. | `program_subject_identities`, identity maps/offerings/requirements, prerequisites, petitions, groups, student records, assessments | Migrations 025/026/029; verified backup and isolated restore. | Applied (recorded) | Version 30 present. Historical identities remain distinct; group, petition, and assessment rows are identity-linked without deleting curriculum data. |
| 031 | `031_standalone_subject_requirement_review.sql` | Adds explicit review interpretation for preserved subject-specific requirements. | `program_subject_identity_requirements`, `schema_versions` | 030; verified backup and isolated restore. | Applied (recorded) | Version 31 present. Existing requirement rows defaulted to `UNRESOLVED`; active student eligibility remains fail-closed pending source-backed review. |
| 035 | `035_cashier_role_and_assessment_forwarding.sql` | Adds the Cashier employee role and append-only Accounting/Cashier workflow event table. The Phase 3.2 preview keeps all Cashier financial actions disabled. | `users`, `group_assessments`, `schema_versions` | Marker 34; existing users/group assessment primary keys and InnoDB tables. | Applied (recorded) | Active database marker 35; all 56 pre-existing business-table fingerprints preserved; workflow event table starts empty. See `docs/PAYMENT_PHASE_3_2_CASHIER_ACCOUNT_AND_UI_PREVIEW_REPORT.md`. |

## Duplicate 006 resolution

The pre-reorganization directory contained two files numbered `006`:

| Original filename | Current filename | Reason for suffix |
| --- | --- | --- |
| `migration_006_academic_subject_catalog.sql` | `006a_academic_subject_catalog.sql` | Large data seed; no version row; alphabetically first. |
| `migration_006_student_password_reset.sql` | `006b_student_password_recovery.sql` | Small OTP enum change; depends on 005; alphabetically second. |

Neither original file wrote a `schema_versions` row. The active version history
therefore cannot prove which one ran. The suffix preserves both identities
without renumbering either migration or writing a new version row. Both remain
`Unverified`.

## Active database version evidence

The active ledger in `evsu_petition_system` was verified on 2026-12-02 and
contains these versions:

```text
1, 2, 8, 10, 11, 12, 13, 15, 16, 17, 19, 20, 21, 22, 23, 24, 25, 26, 29, 30, 31
```

Versions `3`, `9`, `14`, and `18` are absent. Versions `4`, `5`, `6a`, `6b`,
and `7` are not expected in `schema_versions` because those files do not write
version rows. Version `9` and `14` are absent together with their schema
objects, which is consistent with those migrations not being applied. Version
`3` is absent even though its column is present, so its execution path is
unverified. Version `18` is absent although its two columns exist, so it is also
unverified. Versions 27 and 28 remain absent. Versions 25, 26, 29, 30, and 31
are recorded in the active ledger.

## Ordering cautions

- Numeric prefixes describe the reviewed presentation order; they do not prove
  the order used by every past developer.
- `006b` must follow `005`.
- `006a` needs a BSIT or DEMO-BSIT program. On a database where `013` seeded the
  catalog, `013` effectively precedes `006a` even though its number is higher.
- `007` and `008` overlap. `008` is the safe repair; do not replay `007` after
  `008`.
- `010` and `012` are intended to run once. `010` is not idempotent because its
  `CREATE TABLE` lacks `IF NOT EXISTS`.
- `015` is a data seed as well as a schema change. Review its account block
  before production use.
- `023` and `024` must be preserved together: `023` owns the document-import
  provenance tables and `024` owns the verified assignment/cohort fields. The
  canonical schema now contains both.
- `025` follows `017`; `026` follows `007`/`008` and was applied after `025`.
- `030` follows the tested 025/026 sequence and migration 029. `031` extends
  the requirement review fields introduced by 030.

See [`DATABASE_SCHEMA_AUDIT.md`](DATABASE_SCHEMA_AUDIT.md) for the active
database drift and [`INSTALLATION_GUIDE.md`](INSTALLATION_GUIDE.md) for
execution steps.

Migration 027 remains absent. It changes only the nullability of
`petitions.declared_grade`; it does not change existing values or approval,
Accounting, PAOS, or payment data.

Migration 028 is a proposed additive change for reviewed applicability of
curriculum-level academic notes. Existing rows default to `UNREVIEWED` and
continue to block eligibility until an explicitly configured academic
verifier records source-backed scope. It adds a per-note scope decision and
exact curriculum-subject mappings; it does not create or verify prerequisite
records. Migration 028 remains absent.

Migration 029 is required because the existing `subject_prerequisites` rows
were keyed by a curriculum ID and curriculum subject IDs, while the active
catalog includes program subjects without curriculum placements. Migration 029
stores program-scoped review state and exact existing subject IDs; it does not
create curriculum placements or verified academic decisions. Three proposed
CCNA edges remain proposals, with CCNA 213 in `PENDING_CONFIRMATION`; none is
academically verified. Migrations 030 and 031 reconcile exact identities and
leave copied subject requirements unresolved pending source-backed review.
The application account retains only DML privileges; DDL was applied using the
authorized local administrator after backup and restore verification. Active
student eligibility therefore remains fail-closed pending academic review. See
`docs/CURRICULUM_REMOVAL_BACKEND_COMPLETION_REPORT.md` for isolated regression
results and remaining operational acceptance requirements.

Migration 032 is a prepared additive change for petition-linked prerequisite
evidence and preliminary OCR summaries. It keeps evidence attached to the exact
petition and prerequisite identity while leaving the academic record pending
until an authorized reviewer records an outcome. Migration 032 has not been
applied to the active database. It must be tested with Migration 027 in an
isolated schema before any separately authorized deployment.

Migration 040 adds `subject_identity_registry`, whose unique key scopes a
normalized subject code, normalized title, and unit count to a program, plus
`subject_master_aliases` for reviewed canonical mappings. Six database triggers
protect future program mappings and edits, including concurrent writes.
`tools/reconcile_subject_identity_duplicates.php --apply` archives only the
seven verified BSIT formatting duplicates and preserves their historical
offering rows and exact identity details. The active database is at schema
version 40. CCNA 223 remains one master identity with both historical offerings;
its academic placement remains pending because the available term records do
not establish one authoritative placement.

Migration 041 (`041_hitpay_online_payment_attempts.sql`) adds a provider-attempt
registry and sanitized webhook/API audit hashes for HitPay hosted checkout.
It intentionally keeps provider attempts separate from the official `payments`
ledger: sandbox transactions are visible as test results but cannot satisfy
balances, Cashier certification, or Accounting approval. The migration has
**not** been applied to any database. It follows this working tree's existing
039/040 lineage; keep it distinct from the private Phase 9.2 schema-35
candidate, whose migrations 036–038 remain a separate deployment artifact.
Apply only after isolated schema testing and separately authorized deployment.

Migration 042 (`042_active_petition_subjects.sql`) adds
`program_subject_petition_availability`, the single authoritative
program-scoped petition availability record for canonical subjects. Its unique
key `(program_id, subject_id)` guarantees one row per canonical subject even
when several historical identity rows share the same `subject_id`. The migration
seeds one `CLOSED` row for every active subject already linked to a program. It
does not create offerings, batches, petitions, or placement records; those
remain owned by the existing offering and batch workflows. Applied to
`evsu_petition_system` on 2026-12-07 after a verified backup; the active
database is at schema version 42.
