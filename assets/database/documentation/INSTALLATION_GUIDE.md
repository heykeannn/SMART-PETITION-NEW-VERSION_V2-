# Installation guide

This guide covers the canonical schema at
[`../schema/current_schema.sql`](../schema/current_schema.sql), the migrations
under [`../migrations/`](../migrations/), and the active database name
`evsu_petition_system`.

> Back up before any upgrade. Never run a pending migration against a production
> database without review and explicit approval.

## 1. Fresh database installation

### Prerequisites

- XAMPP with MariaDB 10.4+ (or MySQL 8.0.16+).
- PHP 8.x CLI at `C:\xampp\php\php.exe`.
- A `.env` copied from `.env.example` with `DB_HOST`, `DB_PORT`, `DB_DATABASE`,
  `DB_USERNAME`, `DB_PASSWORD`, and a generated `APP_KEY`.
- A database account allowed to create the database and tables.

### Steps

1. Start Apache and MySQL in the XAMPP control panel.
2. Copy `.env.example` to `.env` and set the database values. Do not commit
   `.env`.
3. Generate the application key and place it in `APP_KEY`:

   ```powershell
   C:\xampp\php\php.exe tools/setup.php key
   ```

4. Confirm the target database is empty. The installer refuses a nonempty
   database.
5. Install the canonical schema:

   ```powershell
   C:\xampp\php\php.exe tools/setup.php install
   ```

6. Verify the connection and required login tables:

   ```powershell
   C:\xampp\php\php.exe tools/setup.php check
   ```

7. Create accounts with `tools/create_account.php` as described in
   [`docs/SETUP.md`](../../../docs/SETUP.md). The installer creates no sample
   accounts or production records.

The fresh schema creates 28 tables and seeds `schema_versions` rows `1, 2, 3, 8,
9, 10, 11, 12, 16`. Structures from migrations 13-15 are present, but their
version rows are not seeded by the schema file. This is recorded in the
[migration history](MIGRATION_HISTORY.md) and [audit](DATABASE_SCHEMA_AUDIT.md).

## 2. Upgrading an existing database

### Before changing anything

1. Read [`MIGRATION_HISTORY.md`](MIGRATION_HISTORY.md).
2. Record the current versions:

   ```sql
   SELECT version, installed_at FROM schema_versions ORDER BY version;
   ```

3. Inspect the objects the migration will touch. Treat any unexpected column,
   table, or constraint as a stop condition.
4. Take a verified backup (section 3).

### Applying a migration

Run one file at a time, in the reviewed order, with the target database
selected. For example:

```powershell
& C:\xampp\mysql\bin\mysql.exe -h 127.0.0.1 -u root -p evsu_petition_system --execute="source assets/database/migrations/008_petition_group_assessment_repair.sql"
if ($LASTEXITCODE -ne 0) { throw 'Migration stopped; inspect the error before retrying.' }
```

Use the dedicated migration account when a tool requires elevated privileges:

```powershell
$env:MIGRATE_DB_USERNAME = 'migration_user'
$env:MIGRATE_DB_PASSWORD = 'use-a-secret-store'
C:\xampp\php\php.exe tools/migrate_academic_programs.php
Remove-Item Env:MIGRATE_DB_USERNAME, Env:MIGRATE_DB_PASSWORD
```

Do not put passwords in documentation, source control, or shell history.
`tools/migrate_instructor_rates.php` creates its own pre-migration backup.

### Path-specific cautions

| Migration | Caution |
| --- | --- |
| `002`, `003` | Baseline/version reconciliation. Confirm the starting version before running. |
| `004`, `005` | `004` is repeatable; `005` is one-time because its columns are added unconditionally. |
| `006a` | Data seed. Requires a BSIT or DEMO-BSIT program; otherwise department lookup is NULL and subject inserts fail. |
| `006b` | Must follow `005`. |
| `007`, `008` | Overlapping group-assessment changes. Use `008` for repair; do not replay `007` after `008`. |
| `009` | Optional roster; additive. Without rows, registration keeps its existing checks. |
| `010` | One-time. `CREATE TABLE` lacks `IF NOT EXISTS`; a rerun fails. |
| `011` | Changes role values. Keep `role_migration_011_backup` for audit/reversal. |
| `012` | Review historical Super Admin/later-stage approvals first. Prefer the tool. |
| `013` | Program catalog seed; preserves existing program IDs. Prefer the tool. |
| `014` | Additive and idempotent. |
| `015` | Contains named demo instructor accounts and a shared password hash. Review/remove that block for production. |
| `016` | Prefer the tool, which backs up and verifies rates/departments. |

The active database currently lacks the objects from `009` and `014` and has no
version rows `3`, `9`, or `14`. Do not "fix" that by replaying migrations during
a file-only reorganization. See [`DATABASE_SCHEMA_AUDIT.md`](DATABASE_SCHEMA_AUDIT.md).

## 3. Database backup and restoration

### Backup

```powershell
& C:\xampp\mysql\bin\mysqldump.exe -h 127.0.0.1 -u root -p --single-transaction --routines --triggers --events --result-file=evsu_backup_20261126.sql evsu_petition_system
if ($LASTEXITCODE -ne 0) { throw 'Backup failed; stop here.' }
```

Keep backups outside the project folder and outside Apache's document root.

### Restore

Restore only into a reviewed environment:

```powershell
& C:\xampp\mysql\bin\mysql.exe -h 127.0.0.1 -u root -p evsu_petition_system --execute="source evsu_backup_20261126.sql"
if ($LASTEXITCODE -ne 0) { throw 'Restore failed; inspect the error.' }
```

### Isolated verification

Create a separate database for schema or migration tests. Never test against
`evsu_petition_system`:

```powershell
& C:\xampp\mysql\bin\mysql.exe -u root -e "DROP DATABASE IF EXISTS evsu_reorg_test; CREATE DATABASE evsu_reorg_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
Get-Content assets/database/schema/current_schema.sql -Raw | ForEach-Object { $_ -replace 'evsu_petition_system', 'evsu_reorg_test' } | Set-Content -Encoding UTF8 evsu_reorg_test.sql
& C:\xampp\mysql\bin\mysql.exe -u root evsu_reorg_test --execute="source evsu_reorg_test.sql"
```

Delete the temporary SQL file and test database when finished. The test
database is disposable; the active database is not.

## 4. Migration verification

With the target database selected:

```sql
SELECT version, installed_at FROM schema_versions ORDER BY version;

SELECT table_name FROM information_schema.tables
WHERE table_schema = DATABASE() ORDER BY table_name;

SHOW COLUMNS FROM students;
SHOW COLUMNS FROM student_otps;
SHOW COLUMNS FROM faculty_profiles;

SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('students','student_otps','faculty_profiles')
ORDER BY TABLE_NAME, ORDINAL_POSITION;
```

For the group-assessment repair, also check:

```sql
SHOW TABLES LIKE 'group_assessments';
SHOW COLUMNS FROM group_assessments;
SELECT TABLE_NAME, CONSTRAINT_NAME, COLUMN_NAME,
       REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = DATABASE()
  AND CONSTRAINT_NAME IN ('fk_group_faculty','fk_fee_group_assessment');
```

Run the application checks after migration:

```powershell
C:\xampp\php\php.exe tools/setup.php check
```

Then sign in with each affected role and exercise the relevant screens. Do not
claim a migration or UI path passed unless it was actually executed.

## 5. Troubleshooting

| Symptom | Likely cause | Safe response |
| --- | --- | --- |
| `Refusing to change a nonempty database` | The installer only handles empty databases. | Back up and follow the upgrade path; do not drop the active database. |
| `Duplicate column name` | A one-time migration was replayed. | Confirm the object is correct; do not force the statement. Record the state. |
| `Table already exists` | `010` or another non-idempotent file was replayed. | Inspect the table; do not drop it to make the script pass. |
| `Cannot add or update a child row` (1452) | Required parent rows are missing (for example `006a` without a BSIT program, or `015` without department 1). | Create/review the prerequisite data in the target environment; do not disable foreign keys. |
| `Access denied` or `ALTER command denied` | The application account lacks DDL privileges. | Use a one-time migration account; revert `.env` afterward. |
| `Duplicate entry` in `schema_versions` | The migration was already recorded. | Check the version table; skip the migration. |
| MariaDB rejects `ADD CONSTRAINT IF NOT EXISTS` | MariaDB has no portable syntax for that clause. | Use `008`, which checks `information_schema` and uses prepared statements. |
| Partial changes after a failure | MariaDB DDL commits independently. | Inspect before retrying; restore the backup if the state is inconsistent. |
| Timezone or date mismatch | SQL import timezone differs from PHP connection timezone. | Keep application connections in UTC; do not rely on the import session setting. |

Never use the mysql client's `--force` option: it continues after errors and can
leave a partially migrated database.
