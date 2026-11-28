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

The active database was not modified during this reorganization.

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

The read-only audit of `evsu_petition_system` found these versions:

```text
1, 2, 8, 10, 11, 12, 13, 15, 16
```

Versions `3`, `9`, and `14` are absent. Versions `4`, `5`, `6a`, `6b`, and `7`
are not expected in `schema_versions` because those files do not write version
rows. Version `9` and `14` are absent together with their schema objects, which
is consistent with those migrations not being applied. Version `3` is absent
even though its column is present, so its execution path is unverified.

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

See [`DATABASE_SCHEMA_AUDIT.md`](DATABASE_SCHEMA_AUDIT.md) for the active
database drift and [`INSTALLATION_GUIDE.md`](INSTALLATION_GUIDE.md) for
execution steps.
