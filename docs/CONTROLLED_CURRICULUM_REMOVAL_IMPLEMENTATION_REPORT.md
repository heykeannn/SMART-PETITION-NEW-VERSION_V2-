# Controlled Curriculum Removal Implementation Report

**Date:** 2026-12-01  
**Project:** Smart Petitioned Subject Management System EVSU  
**Implementation status:** **PARTIAL IMPLEMENTATION — BLOCKED at Phase 0**  
**Production readiness:** **NOT READY FOR PRODUCTION**

## 1. Executive summary

The controlled implementation prompt was reviewed and Phase 0 connectivity checks were performed without changing application source, database schema, records, service configuration, credentials, or the existing audit report. The Phase 0 gate failed: XAMPP reports MySQL is not running; no `mysqld` or `mariadbd` process is visible; the configured socket path exists but does not accept a connection; and the application connection probe returns MySQL error 2002.

Per the required execution strategy, work stopped before schema-dependent implementation. No program-subject identity design was committed to code, no migration was prepared, no migration or backup/restore was attempted, no source checkpoint was created, and no regression suite was run. This report records the blocker and the exact work required to resume. It does not claim any curriculum functionality was removed.

## 2. Original audit findings

The source audit in [`COMPREHENSIVE_CURRICULUM_REMOVAL_AUDIT.md`](./COMPREHENSIVE_CURRICULUM_REMOVAL_AUDIT.md) found that student petition eligibility already uses a standalone prerequisite-focused workflow, but curriculum-specific IDs remain shared operational identities for prerequisite edges, verified student subject records, evidence linkage, petition/group identity, PAOS subject display, and Accounting subject inputs. It concluded **NOT READY FOR REMOVAL** until a stable replacement identity and verified mapping are available.

That audit identified 26 runtime PHP files and 17 primary tables in the dependency surface. Its 71 Phase 5.5 assertions are historical results from a disposable schema, not tests rerun for this implementation attempt. The historical reports cannot establish present live database state.

## 3. Phase 0 connectivity findings

### Configuration and service checks

- Project path exists: `/opt/lampp/htdocs/SMART-PETITION-BACKUP`.
- XAMPP path exists: `/opt/lampp`.
- The application uses `DB_HOST` default `127.0.0.1`, `DB_PORT` default `3306`, and database name `evsu_petition_system` (`app/config.php:40-56`). Credentials were not displayed or changed.
- `/opt/lampp/bin/php`, `/opt/lampp/bin/mariadb` (with `mysql` symlink), and `/opt/lampp/lampp` exist.
- XAMPP status output: `MySQL is not running.` It also reports Apache not running, which is not a database failure cause by itself.
- Exact process search found no `mysqld` or `mariadbd` process.
- `/opt/lampp/var/mysql/mysql.sock` exists as a Unix socket, but unauthenticated `mysqladmin` socket ping returns: `Can't connect to local server through socket ... (1)`.
- The status script found a PID file named for the local host but could not read it (`Permission denied`) and could not remove it because the filesystem is read-only. The process search found no matching database daemon. The file is therefore stale or inaccessible from this sandbox; its contents were not read.
- The XAMPP `status` script itself attempted to remove stale PID files for Apache and MariaDB; both removal attempts were denied by the read-only filesystem. No service was started or stopped, and no PID/socket/configuration file was changed.
- TCP port 3306 did not appear as a listener in `ss -ltn`. The `mysqladmin` TCP probe could not create a TCP socket (`errno 1`), consistent with sandbox network restrictions; it does not establish whether a host-level TCP listener exists outside this sandbox.
- Application PDO probe reports MySQL connection error **2002**. No database name/password or connection secret appears in this report.

**Root cause established to the extent possible:** the MariaDB daemon is not running/available inside the current execution environment. The exact host-level reason it stopped cannot be established from this sandbox; the stale/inaccessible PID file and socket are not proof of a running server. No attempt was made to start/restart services, change configuration, repair/remove PID/socket files, or terminate any process.

### Live schema and records

No live schema query could be made. Current migration ledger, schema version, tables, columns, indexes, constraints, triggers, views, subject code conflicts, petitions, academic records/evidence, PAOS documents, assessments, payments, and orphan counts remain **unverified**. Repository migration files 019–028 are not proof of what is installed. Historical Phase 5.5 documentation reports schema 24 on 2026-12-01, while the working tree contains later migration 028; that historical note cannot substitute for a live read.

No backup of the database or private file storage was created because the database was unavailable and its source state could not be captured. No backup checksum or disposable restore was claimed or tested.

## 4. Source protection and working tree

At this check the Git branch is `backup-before-format-20261128`, HEAD is `2f54e451cd2bbfed01a693e70feab05905312936`, and the working tree reports **75 modified/staged entries and 120 untracked entries (195 total)**. The extra untracked entry compared with the audit baseline is the audit report already requested and created; no application source changes were made in this implementation attempt. Existing user changes were preserved. No destructive Git commands, commit, or push were run.

No isolated source copy/checkpoint was created because the mandatory database gate failed and no implementation began. Creating a broad copy without first resolving which local environment files/private academic uploads are safe to include risks duplicating secrets or personal data. The existing working tree remains untouched by this attempt, apart from this requested report and its Obsidian copy.

## 5. Phase status and implementation impact

| Phase | Status | Result |
|---|---|---|
| 0 — Connectivity, baseline protection, backup/restore, disposable DB | **Blocked** | Service not running; no live schema, verified backup restore, or disposable database. Gate failed. |
| 1 — Program-based identity investigation/design | Not started | Requires actual identity rows, duplicate-code results, FK graph and subject policy. |
| 2 — Additive migration | Not started | Migration number/ledger cannot be reconciled. No migration file was created. |
| 3–9 — Admin, prerequisite, student, evidence, petitions, PAOS/Accounting, policy | Not started | Must follow schema and policy gates; no source file was modified. |
| 10 — Operational curriculum retirement | Not started | Explicitly prohibited before prior acceptance gates. No routes or assets were removed or disabled. |
| 11 — Full regression | Not run | No verified disposable database or authenticated isolated browser environment was prepared. |
| 12 — Cleanup | Not started | No cleanup performed. |
| 13 — Documentation | **Blocked-status report created** | This report is recorded in project docs and copied to the requested Obsidian development directory. Historical notes were not rewritten because no new architecture has been validated. |

### Files changed or created

- Created: `docs/CONTROLLED_CURRICULUM_REMOVAL_IMPLEMENTATION_REPORT.md`.
- Created identical Obsidian copy: `/home/kean/Documents/EVSU_Knowledge/04 - Development/CONTROLLED_CURRICULUM_REMOVAL_IMPLEMENTATION_REPORT.md`.
- Application source, migrations, schema dumps, tests, upload progress, PAOS, Accounting, approval workflow, and existing reports: **not modified by this attempt**.
- Removed/archived curriculum components: **none**.
- Database impact: **none**; no connection succeeded and no SQL writes or DDL were attempted.

## 6. Proposed replacement and identity mapping status

No replacement schema or mapping has been implemented. The audited target remains a stable program-scoped subject identity that can retain distinct academic variants and provide verified code/title/units/hours/classification, with prerequisite edges and student records linked to that identity. Legacy `curriculum_subject_id` references must remain readable until individually mapped with source-backed evidence. Ambiguous identities remain unresolved; no identity merge, grade, prerequisite, or verification was fabricated.

The requested conflicts IT 143, IT 323, IT 353 and IT 383A and any additional conflicts have **not** been checked against live data. No replacement IDs or mapping results exist. Migration numbering cannot be safely selected until the live `schema_versions` ledger and repository migration set are reconciled.

## 7. Validation results

### Tests executed in this attempt

- XAMPP status: **MySQL is not running**.
- Exact local process search: no `mysqld`/`mariadbd` process found.
- Unix socket ping: **failed**, socket file exists but connection returns error `(1)`.
- TCP ping: **unable to create socket** (`errno 1`); sandbox network restriction limits the conclusion.
- Application PDO probe: **failed**, connection error 2002.
- Schema, backup/restore, isolated migrations, PHP/JavaScript syntax, PHPUnit/custom PHP suites, browser workflow, financial regression, approval chain and data-integrity tests: **not run**.

No results from prior Phase 5 reports are presented as new test outcomes. The historical Phase 5.5 report records 71 assertions passed in a disposable schema 24 database and synthetic browser checks; those tests were not rerun here and do not validate the proposed new identity model.

## 8. Protected functionality and known constraints

No code was changed, so existing standalone prerequisite enforcement, the adaptive petition application, academic evidence workflow, real-time upload progress, PAOS, Accounting, payments, approval sequence, historical reports and student data were left as found. This is a source-preservation statement, not fresh runtime validation.

Remaining institutional questions from the audit include prerequisite AND/OR/co-requisite semantics, pass thresholds/equivalency and retake precedence, transferee equivalency, verifier authorization, CACR scope, TOPCIT/DICT applicability, Fourth Year Standing, and source interpretation of blank prerequisite cells. The implementation cannot resolve these without authorized academic policy decisions.

## 9. Exact steps required to unblock

1. Restore/start MariaDB through the authorized local XAMPP/host workflow. This agent did not start it because the task requires diagnosis first and this sandbox reports no running daemon; resolve the host-level PID/socket ownership/service state outside this read-only execution context.
2. Re-run a read-only application PDO connection and client ping. Verify actual `DATABASE()` equals `evsu_petition_system`; do not disclose credentials.
3. Capture a protected database and relevant private file-store backup; verify cryptographic checksums and restore into a uniquely named disposable database.
4. Read the live migration ledger and schema metadata; reconcile versions 019–028 and later migrations against `current_schema.sql`, migration history, and actual constraints.
5. Inventory subject identity conflicts, legacy references, row counts and orphan checks in the disposable/authorized read-only baseline. Confirm synthetic test database and upload storage isolation.
6. Protect the 195 existing Git status entries with an approved isolated checkpoint/worktree strategy that excludes secrets and private student files, without altering the current tree.
7. Only then begin additive identity design and implementation. Keep all legacy tables and foreign keys; do not apply any production migration or perform physical cleanup.

If MariaDB cannot be restored or safely isolated, stop here. Do not bypass the gate with schema-file guesses or hand-authored backfills.

## 10. Rollback and production requirements

No rollback was necessary because no implementation or database operation occurred. Future work must be additive and dual-compatible, use a verified backup and disposable restore, retain legacy reads for ambiguous historical records, and use feature-level rollback to the old identity path. Production rollout and physical database cleanup require separate explicit authorization and are outside this task's current phase gate.

## 11. Final status

**PARTIAL IMPLEMENTATION — BLOCKED.** Only Phase 0 diagnostics and this blocker report were completed. The operational curriculum removal, program-based identity model, migration, workflows, and full regression remain unimplemented. **NOT READY FOR PRODUCTION.**

No production migration, data change, curriculum activation, academic verification, PAOS/Accounting alteration, approval change, or destructive cleanup was performed.

## Obsidian backlinks

- [[COMPREHENSIVE_CURRICULUM_REMOVAL_AUDIT]]
- [[System Architecture]]
- [[Schema and Relationships]]
- [[Curriculum and Prerequisite Validation]]
- [[Implementation Status and Open Issues]]
- [[Petition Approval]]
- [[Accounting and Payment]]
- [[PAOS Generation]]
- [[STANDALONE_PREREQUISITE_MANAGEMENT_IMPLEMENTATION_REPORT]]
- [[STUDENT_PROOF_UPLOAD_PROGRESS_IMPLEMENTATION_REPORT]]
