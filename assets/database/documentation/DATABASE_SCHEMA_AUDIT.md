# Database schema audit

**Audit date:** 2026-11-26
**Scope:** `assets/database/` and the active `evsu_petition_system` database.
**Mode:** read-only for the active database. No schema or data changes were
applied during the file reorganization.

## Baseline

| Item | Observation |
| --- | --- |
| Server | MariaDB 10.4.32 |
| Active database | `evsu_petition_system` |
| Table count | 28 |
| Recorded versions | `1, 2, 8, 10, 11, 12, 13, 15, 16` |
| Authoritative file | `schema/current_schema.sql` (formerly `schema.sql`) |
| Fresh-install table count | 28 |

The active table set contains `role_migration_011_backup` but not
`official_student_roster`. The fresh schema contains
`official_student_roster` but not `role_migration_011_backup`. Both have 28
tables because those two objects swap places.

## Findings

### 1. Duplicate migration number 006

Two different files used number `006`:

- `migration_006_academic_subject_catalog.sql`
- `migration_006_student_password_reset.sql`

Neither file wrote a `schema_versions` row. The active version history cannot
prove which one ran. This was the uncertain-history condition that paused the
first pass.

**Resolution applied:** distinct suffixes `006a` and `006b` were assigned,
contents were preserved, and both statuses are `Unverified` in
[`MIGRATION_HISTORY.md`](MIGRATION_HISTORY.md). No version row was invented.

### 2. Active database lacks the official student roster

- `official_student_roster` is absent.
- `schema_versions` has no version `9`.
- `009_official_student_roster.sql` records version 9 when run.

This is consistent with migration 009 not being applied. The feature is
optional; registration keeps its email-domain and OTP checks while the table is
absent or empty.

**Not fixed during this reorganization.**

### 3. Active database lacks `students.middle_name`

- `students.middle_name` is absent.
- `schema_versions` has no version `14`.
- `014_student_middle_name_support.sql` records version 14 when run.

This is consistent with migration 014 not being applied.

**Not fixed during this reorganization.**

### 4. Migration backup table exists in the active database

- `role_migration_011_backup` exists.
- Version `11` is recorded.
- The table is created by `011_superadmin_role_permissions.sql` and retains the
  old/new role mapping for audit or reversal.

This is expected for an installation that applied migration 011. It is not part
of a fresh schema import.

**Not removed or modified.**

### 5. Version 3 is absent although its column exists

- `users.must_change_password` exists in the active database.
- `schema_versions` has no version `3`.
- The `003` SQL file only alters the column; the version row is written by
  `tools/migrate_database.php` after validation.

The column may have come from the canonical schema or a manual run. The actual
execution path is unverified. Status: `Unverified`.

### 6. Migrations 4, 5, 6a, 6b, and 7 never write version rows

These files are real migrations but intentionally do not insert into
`schema_versions`. Their absence from the version table is not evidence that
they did not run. Their status remains `Unverified` unless a separate, reliable
record is found.

### 7. Fresh schema seeds structures and versions inconsistently for 13-15

`schema/current_schema.sql` includes the structures introduced by migrations
13, 14, and 15:

- program `category`, `sort_order`, and `is_active`;
- `students.middle_name`;
- `faculty_subjects`.

However, it seeds version rows only for `1, 2, 3, 8, 9, 10, 11, 12, 16`. It does
not insert `13`, `14`, or `15`. This is a documentation/traceability
inconsistency, not a runtime failure: `app/database_schema.php` validates the
baseline version 12 and the required objects.

**Not changed during this reorganization** because altering version seed rows
would change migration identity and could affect validation behavior.

### 8. Migration 015 contains demo account data

`015_faculty_subject_assignments.sql` creates the optional `faculty_subjects`
table and also inserts five named faculty users, employee rows, and faculty
profiles. The users share a pre-computed password hash.

This is a schema-plus-demo-seed migration, not a pure structural change.
**Review or remove the seed block before production use.** It was preserved as
historical content; no account was created or modified during this audit.

### 9. Migrations 007 and 008 overlap

`007` creates `group_assessments`, adds assignment columns, and adds named
constraints without `IF NOT EXISTS`. `008` is an idempotent additive repair for
the same objects and records version 8.

Do not replay `007` after `008`. Use `008` when the state is unknown.

### 10. `migration_phase3_management.sql` had no sequence number

The file records version `2`, adds the faculty role, and creates
`faculty_profiles`. It was mapped to
`migrations/002_phase3_faculty_management.sql` to match its recorded version and
to sort before `003`.

### 11. Migration history has no checksum or filename column

`schema_versions` stores only `version` and `installed_at`. Renaming files does
not invalidate version rows because no filename or checksum is stored. The
reorganization therefore preserves the existing records while updating the
documentation mapping.

## Active database verification after reorganization

The following were checked read-only after the file changes:

- table count remained 28;
- `official_student_roster` remained absent;
- `students.middle_name` remained absent;
- `role_migration_011_backup` remained present;
- recorded versions remained `1, 2, 8, 10, 11, 12, 13, 15, 16`.

No SQL migration was executed against `evsu_petition_system`.

## Recommendations (not performed)

1. Review and approve `009` and `014` before applying them to the active
   database.
2. Keep `role_migration_011_backup` until the role migration is formally closed.
3. Decide whether fresh installs should seed versions `13`, `14`, and `15`, and
   document the decision before changing `current_schema.sql`.
4. Remove or replace the demo account block in `015` for production deployments.
5. Add a migration ledger with filename/checksum if reproducible migration
   tracking becomes a requirement.
