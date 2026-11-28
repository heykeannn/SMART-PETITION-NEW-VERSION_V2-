# Application database

This directory contains the SQL definitions, upgrade migrations, historical
designs, and documentation for the Smart Petitioned Subject Management System
(EVSU).

## Authoritative schema

[`schema/current_schema.sql`](schema/current_schema.sql) is the canonical
fresh-install schema used by `tools/setup.php install`. It creates the 28 tables
required by the current PHP application, including student OTP/password login,
employee login, petitions, approvals, assessments, payments, notifications, and
audit logging. It contains no accounts or production records.

The legacy and v2 files under [`legacy/`](legacy/) are historical references.
They are not upgrade paths and must not be imported over the current schema.

## Directory structure

```text
assets/database/
├── README.md
├── schema/
│   └── current_schema.sql
├── migrations/
│   ├── 002_phase3_faculty_management.sql
│   ├── 003_schema_reconciliation.sql
│   ├── 004_individual_petition_management.sql
│   ├── 005_student_account_registration.sql
│   ├── 006a_academic_subject_catalog.sql
│   ├── 006b_student_password_recovery.sql
│   ├── 007_petition_group_fee_assessments.sql
│   ├── 008_petition_group_assessment_repair.sql
│   ├── 009_official_student_roster.sql
│   ├── 010_system_configuration_settings.sql
│   ├── 011_superadmin_role_permissions.sql
│   ├── 012_admin_cancellation_notifications.sql
│   ├── 013_academic_program_management.sql
│   ├── 014_student_middle_name_support.sql
│   ├── 015_faculty_subject_assignments.sql
│   └── 016_accounting_instructor_rates.sql
├── legacy/
│   ├── legacy_schema.sql
│   └── v2_schema_proposal.sql
└── documentation/
    ├── DATABASE_SCHEMA_AUDIT.md
    ├── DATABASE_STRUCTURE.md
    ├── INSTALLATION_GUIDE.md
    └── MIGRATION_HISTORY.md
```

| Folder | Purpose |
| --- | --- |
| `schema/` | The single authoritative fresh-install schema. |
| `migrations/` | Ordered, historical upgrade scripts for existing databases. |
| `legacy/` | Superseded and review-only designs kept for audit and comparison. |
| `documentation/` | Structure, migration tracking, installation, and audit notes. |

## Fresh installation

Use `tools/setup.php install`; it refuses to overwrite a nonempty database:

```powershell
C:\xampp\php\php.exe tools/setup.php key
C:\xampp\php\php.exe tools/setup.php install
C:\xampp\php\php.exe tools/setup.php check
```

The installer reads `schema/current_schema.sql`, replaces the database name with
`DB_DATABASE`, strips SQL comments, and executes the statements. See
[`documentation/INSTALLATION_GUIDE.md`](documentation/INSTALLATION_GUIDE.md).

## Existing database upgrades

Back up first, read
[`documentation/MIGRATION_HISTORY.md`](documentation/MIGRATION_HISTORY.md), and
apply one reviewed migration at a time. The active database's recorded versions
must be checked before choosing a path. Do not execute pending or historical
migrations against the active `evsu_petition_system` database without explicit
approval.

Key ordering notes:

- `002` through `005` establish the canonical version 2/3 baseline and login
  extensions.
- `006a` and `006b` resolve the historical duplicate `006` number. They are
  independent of each other: `006b` requires `005`; `006a` requires a BSIT or
  DEMO-BSIT program and its referenced academic rows.
- `007` is the original group-assessment addition. `008` is the idempotent
  additive repair and supersedes replaying `007`. Do not run both blindly.
- `009` (official roster) and `014` (middle name) are optional/additive, but the
  active database currently does not have either change. See the audit.
- `015` contains named demo instructor accounts and a shared pre-computed
  password hash. Review or remove that seed block before production use.
- `016` should be run through `tools/migrate_instructor_rates.php`, which takes a
  pre-migration backup and verifies the result.

## MariaDB compatibility

The schema targets MariaDB 10.4+ / MySQL 8.0.16+. MariaDB supports
`ADD COLUMN IF NOT EXISTS` but not a portable `ADD CONSTRAINT IF NOT EXISTS`;
`008` uses `information_schema` plus prepared statements for that reason. DDL
commits independently in MariaDB, so a failed migration can leave partial
changes. Inspect before retrying, and never use the mysql client's `--force`
option.

## Historical filename mapping

| Original filename | Current path |
| --- | --- |
| `schema.sql` | `schema/current_schema.sql` |
| `schema_legacy.sql` | `legacy/legacy_schema.sql` |
| `schema_v2.sql` | `legacy/v2_schema_proposal.sql` |
| `migration_phase3_management.sql` | `migrations/002_phase3_faculty_management.sql` |
| `migration_003_schema_reconciliation.sql` | `migrations/003_schema_reconciliation.sql` |
| `migration_004_individual_petitions.sql` | `migrations/004_individual_petition_management.sql` |
| `migration_005_student_registration.sql` | `migrations/005_student_account_registration.sql` |
| `migration_006_academic_subject_catalog.sql` | `migrations/006a_academic_subject_catalog.sql` |
| `migration_006_student_password_reset.sql` | `migrations/006b_student_password_recovery.sql` |
| `migration_007_group_assessments.sql` | `migrations/007_petition_group_fee_assessments.sql` |
| `migration_008_repair_group_assessments.sql` | `migrations/008_petition_group_assessment_repair.sql` |
| `migration_009_official_student_roster.sql` | `migrations/009_official_student_roster.sql` |
| `migration_010_system_settings.sql` | `migrations/010_system_configuration_settings.sql` |
| `migration_011_superadmin_role.sql` | `migrations/011_superadmin_role_permissions.sql` |
| `migration_012_admin_cancellation_notifications.sql` | `migrations/012_admin_cancellation_notifications.sql` |
| `migration_013_academic_programs.sql` | `migrations/013_academic_program_management.sql` |
| `migration_014_student_middle_name.sql` | `migrations/014_student_middle_name_support.sql` |
| `migration_015_faculty_subjects.sql` | `migrations/015_faculty_subject_assignments.sql` |
| `migration_016_accounting_instructor_rates.sql` | `migrations/016_accounting_instructor_rates.sql` |

## Historical policy note

An eligible student may submit individually. Participation count does not gate
submission or approval. Existing eligibility checks and the five-stage
authorized approval workflow still apply; submission does not automatically
approve a petition. The historical eight-petitioner assumption belongs only to
the v2 proposal and does not apply to the current application.
