# GPC schema 043/044 production-review candidate

This package is separate from `assets/database/migrations/043_group_payment_certification.sql` and `044_gpc_immutable_documents.sql`. Those original files remain unchanged and staging-labeled. This directory is not scanned by the application's general migration runner.

The candidate adds four GPC tables, their restrictive foreign keys, checks, unique/index constraints, and the two nullable immutable-document metadata columns. It does not update or delete payments, fee assessments, receipt references, approvals, PAOS records, or existing GPC rows. Schema markers 043 and 044 are inserted only after post-DDL checks pass. The candidate uses InnoDB and MariaDB 10.6+ syntax; it was prepared for the observed MariaDB 10.11 series.

`apply.php` defaults to read-only dry-run mode. It requires an allowlisted exact target name in both `--target` and `--confirm-target`, requires `DB_DATABASE` to match, verifies `DATABASE()` and `CURRENT_USER()`, checks that DDL grants are scoped to that database, requires schema 035 and its base tables, and serializes runs with a database advisory lock. It verifies columns, indexes, foreign keys, InnoDB engines, and markers. It fails closed on mismatched existing definitions. DDL is additive and repeat-safe; MariaDB DDL auto-commits, so an interrupted run must be inspected and safely re-run rather than rolled back with destructive SQL.

## Commands

Read-only dry run on the authorized isolated database:

```sh
php deployment/gpc_043_044_candidate/apply.php \
  --target=evsu_paymongo_test_652dc5203f \
  --confirm-target=evsu_paymongo_test_652dc5203f \
  --dry-run
```

Apply to the isolated test database only after an authorized test migration account is provisioned:

```sh
php deployment/gpc_043_044_candidate/apply.php \
  --target=evsu_paymongo_test_652dc5203f \
  --confirm-target=evsu_paymongo_test_652dc5203f \
  --apply
```

An institutional apply is blocked unless the DBA supplies a scoped migration account, sets `GPC_PRODUCTION_DBA_AUTHORIZED=1` in the protected migration process, and passes both a change approval reference and a verified backup reference:

```sh
php deployment/gpc_043_044_candidate/apply.php \
  --target=evsu_petition_system \
  --confirm-target=evsu_petition_system \
  --approval-ref=CHANGE-REFERENCE \
  --backup-reference=BACKUP-REFERENCE \
  --apply
```

Never put database passwords in command arguments or output. Do not run the institutional command until an authorized DBA has reviewed/approved these candidate DDL files, maintenance timing, backup, legacy assessment treatment, and the required production change authorization. No command above activates the GPC application flag.

## Backup and rollback requirements

No Option A-specific pre-change checkpoint was located in the current repository or searched staging/temp locations. Before any institutional DDL or flag change, the DBA must locate and verify the original checkpoint or create a new protected pre-activation backup without overwriting existing backups.

1. Quiesce application/database writers for the maintenance window.
2. Back up the full institutional database, application source, protected runtime configuration, and private `UPLOAD_DIR` including GPC/PAOS files. Encrypt the database archive and store its key separately; record SHA-256 values.
3. Restore the backup into a private recovery environment and verify schema/data fingerprints and file hashes before applying this candidate.
4. For source/config rollback, restore the saved source snapshot and prior flag values. Do not drop GPC tables or delete GPC rows as an automatic rollback. Do not restore the whole institutional database without separate authorization and reconciliation of writes made after the backup.
5. Keep `GPC_ACCOUNTING_APPROVAL_REQUIRED=0` until both schema validation and deployment authorization have passed. PayMongo and executive-mock flags remain disabled.

### Interrupted or partially applied migration

MariaDB DDL auto-commits, so the runner cannot roll back all `CREATE TABLE`/`ALTER TABLE` statements as one transaction. It records marker 043 only after all 043 objects validate, then records 044 only after the document metadata validates. If a DDL statement or validation fails, stop the application change, keep the GPC flag disabled, retain the error, and inspect schema metadata. Do not drop tables or edit financial rows. After DBA review and correction of the cause, the guarded runner can be rerun: additions use `IF NOT EXISTS` and markers use `INSERT IGNORE`. A mismatched existing definition must fail closed and be handled through a separately reviewed repair plan.

## Validation scope

The candidate was checked against the existing isolated database `evsu_paymongo_test_652dc5203f` on MariaDB 10.11.19. Dry-run confirmed schema 035, markers 043/044, all four GPC tables, and both document metadata columns, with `ddl_executed=false`. The guarded repeat-safe apply then returned `schema validated` and markers `[35, 43, 44]`; no payment, assessment, receipt, approval, or PAOS rows are written by these migrations. This validates identity and idempotent recognition of the installed schema; it does **not** validate a fresh install on an empty database.

The institutional database was inspected read-only only. Its identity was `evsu_petition_system`, MariaDB 10.11.19, with marker 035 present and 043/044 absent. The relevant baseline parent tables and integer key types are compatible with the candidate foreign keys. No institutional DDL or data mutation was run. An aggregate-only query found 8 issued assessments, of which 3 lack a recorded Cashier `published` workflow event; those legacy cases need case-by-case authorized reconciliation and must not receive fabricated events.

The existing Cashier publish action accepts a forwarded `draft` assessment and issues individual fee obligations; it rejects already-issued assessments. The three legacy issued assessments cannot truthfully be republished through that action, and GPC correctly keeps them ineligible without the original publication event. Keep the GPC approval gate disabled while these groups use the existing payment and approval path. If policy requires the GPC gate for them, the institution must approve a separate auditable legacy-reconciliation path that preserves existing assessments, payments, and ORs and records a truthful current reconciliation. Do not backfill a `published` event, fabricate a certification, or create duplicate obligations.

See [VALIDATION.md](./VALIDATION.md) for the run record and exact deployment gate. The production candidate remains unapproved and must not be applied until the DBA authorizations and backup/restore prerequisites above are complete.
