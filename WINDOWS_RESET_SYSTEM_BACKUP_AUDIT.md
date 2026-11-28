# Windows Reset System Backup Audit — Smart Petitioned Subject Management System (EVSU)

**Audit date:** 2026-11-28  
**Project root:** `C:\xampp\htdocs\Smart_Petitioned_Subject_Management_System_EVSU-main`  
**Mode:** Read-only discovery and planning. **No backup/export/restore operation has been executed.**  
**Approval gate:** The commands in this report are proposals only. Do not run them until you have reviewed and approved this report.

> Secrets are not reproduced in this report. `.env`, `APP_KEY`, DB/SMTP credentials, API keys, tokens, session/OAuth state, and private keys are referred to by key name or path only. No private config was uploaded to GitHub; no commit, push, fetch, pull, clone, or archive was performed. A read-only `git ls-remote --heads origin` query was used to identify the remote branch name; it uploads no repository data.

---

## Executive summary

Cloning GitHub alone **will not restore this system**. The local working tree contains substantial uncommitted and untracked work, ignored local files, generated documents, private uploads, database records, and installed dependencies that are absent from the repository.

Key findings:

| Area | Finding |
|---|---|
| Git | Local branch `master` at `51019ee`; remote has only branch `main` at `4074645`; no remote-tracking refs or upstream. Push state cannot be verified locally. Treat GitHub as incomplete. |
| Working tree | 228 tracked files in HEAD, but 72 modified tracked files, 19 staged database-path renames that are also modified, and 86 untracked files. |
| Live application data | MySQL/MariaDB at `127.0.0.1:3306`, database `evsu_petition_system`, approximately 2.08 MiB and 38 tables. Database records are not in Git. |
| Private uploads | `C:\xampp\evsu_uploads` holds student petition documents, a generated PAOS PDF, and SQL backups. It is outside the project root and ignored by Git. |
| PAOS documents | PDF bytes are stored in `C:\xampp\evsu_uploads\paos`; metadata and snapshots are in DB tables. Both sides must be restored together. |
| Dependencies | `vendor/tcpdf` is untracked and not recoverable from a GitHub clone; there is no root `composer.json`. `vendor/PHPMailer` is tracked. |
| Curriculum | `assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv` and template CSV are untracked but required for curriculum import work. |
| Python environment | `.venv` is 226.67 MiB and reinstallable; no `requirements.txt` exists. Package versions are recorded in this report. |
| Runtime datadir | `.runtime/mysql` is a 123.19 MiB stale one-off MariaDB datadir configured for port `13367`. It contains no application tables; the live DB is in `C:\xampp\mysql\data` on port 3306. Exclude it. |
| Existing SQL dumps | Newest dump is from 2026-11-22 and covers only 22 of 38 current tables; it predates PAOS and academic changes. A fresh logical export is mandatory. |
| Disk | `C:` has about 2.81 GiB free; `D:` has about 85.65 GiB free. Prefer `D:` or an external encrypted drive for backups. |
| Secrets | `.env`, `.codex/auth.json`, `~/.config/opencode/service.json`, VS Code secret storage, Codex session state, and XAMPP password files require separate encrypted handling or reauthentication. |

Recommended minimal recovery set is approximately **15–20 MiB** plus encrypted secrets: source/assets/docs, uncommitted working tree overlay, Git bundle, `vendor/`, upload directory, existing valid SQL snapshots, and a fresh logical DB dump. Including `.venv` and the old `.runtime/mysql` datadir raises the total to roughly **360 MiB**.

---

## Audit scope and method

Inspected read-only:

- Project source, hidden files, ignored files, SQL schema/migrations, CSV datasets, docs, tools, tests, assets, and generated artifacts.
- `.env` values were referenced by key only; sensitive values were redacted.
- Git worktree/index/refs and remote ref names from local Git commands plus a read-only `ls-remote`.
- Live MariaDB connection settings and database existence/size from read-only `SHOW`/`information_schema` queries.
- XAMPP/Apache/PHP/MariaDB versions and non-secret configuration.
- VS Code, Claude Code, OpenCode, Codex, Cursor, Gemini/Antigravity, Cline, MCP, and FreeLLMAPI config locations.
- Windows processes, PATH entries, scheduled tasks, and services relevant to the stack.

Not performed:

- No `mysqldump`, `robocopy`, `git bundle`, archive creation, export, or restore.
- No file creation outside this report.
- No database modification, migration, import, or export.
- No software install/uninstall, service change, Windows setting change, commit, push, or upload of private config.
- No password/API key/token value is printed in this report.

---

# Phase 1 — Project file inventory

## 1.1 Size summary

Measured with recursive PowerShell `Length` sums.

| Top-level | Files | Bytes | MiB |
|---|---:|---:|---:|
| `.venv` | 3,244 | 237,685,333 | 226.67 |
| `.runtime` | 111 | 129,176,174 | 123.19 |
| `.git` | 1,229 | 5,350,812 | 5.10 |
| `vendor` | 33 | 3,368,233 | 3.21 |
| `assets` | 113 | 1,890,084 | 1.80 |
| `tmp` | 12 | 438,753 | 0.42 |
| `docs` | 23 | 314,099 | 0.30 |
| `superadmin` | 19 | 264,010 | 0.25 |
| `app` | 34 | 241,322 | 0.23 |
| Root files | 17 | 240,495 | 0.23 |
| `tests` | 24 | 179,384 | 0.17 |
| `tools` | 19 | 96,707 | 0.09 |
| `department_head` | 8 | 90,029 | 0.09 |
| `student` | 13 | 72,653 | 0.07 |
| `campusdirector` | 2 | 39,697 | 0.04 |
| `accounting` | 4 | 31,789 | 0.03 |
| `president` | 1 | 15,508 | 0.01 |
| `vicepresident` | 1 | 15,489 | 0.01 |
| `employee` | 3 | 8,690 | 0.01 |
| `faculty` | 1 | 1,803 | 0.00 |
| `.vscode` | 1 | 1,552 | 0.00 |
| `.claude` | 1 | 123 | 0.00 |
| **Project total** | **4,913** | **379,522,739** | **361.94** |
| `C:\xampp\evsu_uploads` | 10 | 2,029,433 | 1.94 |
| `C:\xampp\evsu_backups` | 7 | 794,391 | 0.76 |

Estimated backup size:

| Scenario | MiB |
|---|---:|
| All project files | 361.94 |
| Exclude `.venv` and `vendor` | 132.05 |
| Exclude `.venv`, `vendor`, `.runtime`, `tmp` | 8.44 |
| Exclude `.venv`, `vendor`, `.runtime`, `tmp`, `.git` | 3.34 |
| Recommended minimal set: core working tree + Git bundle + `vendor` + uploads + DB dump | ~15–20 |
| Full project plus external uploads | 363.88 |

## 1.2 Required inventory table

| File or Directory | Current Location | Size | Priority | Backup Required | Restoration Method |
|---|---|---:|---|---|---|
| Project root source tree (PHP, CSS, JS, images, tests, tools, docs) | `C:\xampp\htdocs\Smart_Petitioned_Subject_Management_System_EVSU-main` | 3.34 MiB excluding `.git`, `.venv`, `.runtime`, `vendor`, `tmp` | CRITICAL | Yes | Copy full working tree; do not rely on Git clone because of 72 modified, 19 renamed-modified, and 86 untracked files. |
| `.git` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\.git` | 5.10 MiB | CRITICAL | Yes | Prefer `git bundle create ... --all`; retains HEAD, local tag, and agent checkpoint refs. |
| `.env` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\.env` | 962 bytes | CRITICAL | Yes, encrypted separately | Restore privately or recreate from `.env.example`; contains `APP_KEY`, DB/SMTP credentials, session and upload settings. Rotate secrets if not preserving exactly. |
| `.env.example` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\.env.example` | 947 bytes | RECOMMENDED | Yes | Restore from working tree; safe template. |
| `.gitignore` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\.gitignore` | 156 bytes | CRITICAL | Yes | Restore working-tree version; it ignores `.env`, runtime, uploads, PDFs, logs, archives, and most SQL dumps. |
| `.htaccess` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\.htaccess` | 315 bytes | CRITICAL | Yes | Restore working-tree version; verify Apache `AllowOverride All` and `mod_rewrite`. |
| `app/` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\app` | 241,322 bytes / 34 files | CRITICAL | Yes | Copy entire directory; includes untracked PAOS and curriculum modules. |
| Role page directories | `accounting\`, `campusdirector\`, `department_head\`, `employee\`, `faculty\`, `president\`, `student\`, `superadmin\`, `vicepresident\` | 579,067 bytes / 69 files | CRITICAL | Yes | Copy entire directories from working tree. |
| Root PHP routers and workflows | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\*.php` | 223,021 bytes | CRITICAL | Yes | Copy working-tree files, including untracked `paos_document.php`, `paos_documents.php`, and `test_paos_pdf.php`. |
| `assets/css/`, `assets/js/`, `assets/icons/`, `assets/image/` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\assets` | 1.80 MiB / 113 files | CRITICAL | Yes | Copy whole `assets` directory; contains untracked PAOS/skeleton CSS/JS and logos/fonts used by generated PDFs. |
| `assets/database/schema/current_schema.sql` | `...\assets\database\schema\current_schema.sql` | 17,653 bytes | CRITICAL | Yes | Copy working-tree file; canonical fresh-install schema, but it does not include PAOS tables. |
| `assets/database/migrations/` | `...\assets\database\migrations` | 21 SQL files | CRITICAL | Yes | Copy all files, especially untracked `017`–`022`; do not reapply blindly. |
| `assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv` | `...\assets\database\curriculum\BSIT_CURRICULUM_2025_2026.csv` | 16,557 bytes | CRITICAL | Yes | Copy from working tree; untracked and referenced by import safety tools. |
| `assets/templates/curriculum_import_template.csv` | `...\assets\templates\curriculum_import_template.csv` | 590 bytes | CRITICAL | Yes | Copy from working tree; linked from curriculum management UI. |
| `assets/database/documentation/` and `assets/database/README.md` | `...\assets\database` | 4 docs + README | RECOMMENDED | Yes | Copy; records migration ordering and schema decisions. |
| `docs/` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\docs` | 314,099 bytes / 23 files | RECOMMENDED | Yes | Copy entire directory; PAOS/Phase 2–5 audit reports exist only untracked. |
| `tools/` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\tools` | 96,707 bytes / 19 files | CRITICAL | Yes | Copy entire directory; includes untracked PAOS/academic migration tools. |
| `tests/` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\tests` | 179,384 bytes / 24 files | RECOMMENDED | Yes | Copy entire directory; one test is untracked and many are modified. |
| `MEMORY.md` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\MEMORY.md` | 506 bytes | RECOMMENDED | Yes | Copy from working tree; untracked PAOS progress notes. |
| `PAOS.pdf` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\PAOS.pdf` | 177,257 bytes | RECOMMENDED | Yes | Copy explicitly; ignored by Git and hidden over HTTP. |
| `vendor/PHPMailer/` | `...\vendor\PHPMailer` | 278,055 bytes / 5 files | CRITICAL | Yes | Restore from working tree or Git; used by `app/mail.php`. |
| `vendor/tcpdf/` | `...\vendor\tcpdf` | 3,090,178 bytes / 28 files | CRITICAL | Yes | Copy explicitly; untracked and required by `app/paos_pdf.php`. No root Composer manifest exists. |
| `.runtime/` excluding old MySQL datadir | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\.runtime` | ~2,487 bytes excluding `.runtime/mysql` | RECOMMENDED | Yes | Copy `.runtime/configure_login_database.php` and old SQL dump; skip sessions/logs. |
| `.runtime/mysql/` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\.runtime\mysql` | 123.19 MiB | UNNECESSARY | No | Stale one-off datadir on port `13367`; contains only `mysql`, `performance_schema`, and `test`, no application data. Exclude. |
| `.runtime/evsu_before_group_repair_20261122_2330.sql` | `...\ .runtime\evsu_before_group_repair_20261122_2330.sql` | 51,674 bytes | RECOMMENDED | Yes | Copy as historical snapshot; contains data, encrypt at rest. |
| `.runtime/sessions/` | `...\ .runtime\sessions` | 489 bytes / 5 files | LOW | No | Do not restore; require users to sign in again. |
| `.runtime/*.log` | `...\ .runtime\*.log` | 5,082 bytes | LOW | No | Skip logs. |
| `tmp/` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\tmp` | 438,753 bytes / 12 files | LOW / OPTIONAL | No | Debug scripts and render screenshots; omit from minimal backup unless needed as evidence. |
| `.vscode/launch.json` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\.vscode\launch.json` | 1,552 bytes | RECOMMENDED | Yes | Restore from working tree. |
| `.claude/scheduled_tasks.lock` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\.claude\scheduled_tasks.lock` | 123 bytes | LOW | No | Stale agent lock; do not restore. |
| Student petition uploads | `C:\xampp\evsu_uploads\*.png`, `*.pdf` | 7 files, ~1.63 MiB | CRITICAL | Yes | Copy entire directory preserving names; DB `petition_documents.storage_key` references these exact hashes. |
| Generated PAOS PDFs | `C:\xampp\evsu_uploads\paos\*.pdf` | 139,803 bytes observed | CRITICAL | Yes | Copy `paos\` subfolder; DB `paos_document_versions.file_key` and `sha256` reference these files. |
| SQL snapshots under upload root | `C:\xampp\evsu_uploads\backups\*.sql` | 225,490 bytes / 2 files | CRITICAL | Yes | Copy; used in verified PAOS recovery. Encrypt at rest. |
| Existing DB snapshots | `C:\xampp\evsu_backups\*.sql` | 794,391 bytes / 7 files (2 are zero-byte) | RECOMMENDED | Yes | Copy valid snapshots only; zero-byte files are invalid. Encrypt at rest. All are historical, not a substitute for a fresh dump. |
| Downloads SQL dumps | `C:\Users\magla\Downloads\evsu_petition_system.sql`, `127_0_0_1.sql`, `127_0_0_1 (1).sql` | 243,169 bytes total | LOW / STALE | Optional | Keep only for audit history; each covers 22 of 38 current tables and predates PAOS/academic changes. Encrypt at rest. |
| `.venv/` | `...\Smart_Petitioned_Subject_Management_System_EVSU-main\.venv` | 226.67 MiB / 3,244 files | REINSTALLABLE | No | Recreate from package list in §5.3 if PDF/OCR analysis is still needed. |
| Composer/npm manifests | Project root | Absent | N/A | N/A | No `composer.json`, `composer.lock`, `package.json`, or `package-lock.json`; dependencies are vendored manually. |

## 1.3 Duplicate and rename traps

- SQL files were reorganized from root-level `assets/database/*.sql` into `schema/`, `migrations/`, and `legacy/`. Git has 19 staged renames, but the files were also modified afterward. Use the current working-tree paths, not old HEAD paths.
- Some CSS files are byte-identical (`admin_approved.css`, `admin_pending.css`, `admin_rejected.css`; and three role dashboard CSS files). Do not delete them without checking usage.
- Two pairs of uploaded PNGs are exact duplicates. Do not delete either until `petition_documents.storage_key` confirms they are orphaned.
- `current_schema.sql` lacks PAOS tables. Fresh installs need migration `017_paos_document_registry.sql` and only approved academic migrations afterward.
- `storage/` and `uploads/` directories do not exist inside the project; `.env` points uploads to `C:\xampp\evsu_uploads`.

---

# Phase 2 — Database audit

## 2.1 Connection and live server

Source of truth: `.env`, loaded by `app/config.php`.

| Setting | Verified value |
|---|---|
| Host / port | `127.0.0.1:3306` |
| Database | `evsu_petition_system` |
| Username | `<DB_USERNAME>` from `.env` — redacted here |
| Password | `[REDACTED]` in `.env` |
| Charset | `utf8mb4` |
| Session timezone | UTC (`SET time_zone = '+00:00'`) |
| PDO options | `ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES=false` |
| Migrations credentials | `MIGRATE_DB_USERNAME` / `MIGRATE_DB_PASSWORD` exist in `.env.example` but are not set in live `.env` |

Live connectivity was verified through both the project PDO connection and `mysql.exe`. The running server is MariaDB `10.4.32-MariaDB`, hostname `KENUO`, port `3306`, datadir `C:\xampp\mysql\data\`, basedir `C:/xampp/mysql`, PID 1232, started with `--defaults-file=C:\xampp\mysql\bin\my.ini --standalone`.

**Privilege finding:** the runtime app account has only `SELECT, INSERT, UPDATE, DELETE` on `evsu_petition_system` and no DDL, `LOCK TABLES`, or global `PROCESS` privilege. It has broad rights on leftover `evsu_test_*` databases. A complete dump with routines/triggers/events should use a dedicated backup/admin account. The local `root`@`localhost` account accepts an empty password from loopback; this should be fixed after restoration.

## 2.2 Databases present

| Database | Base tables | Approx. rows | Bytes | Role |
|---|---:|---:|---:|---|
| **`evsu_petition_system`** | **38** | **1,061** (exact **1,065**) | **2.18 MB** | **Primary / actively used by application** |
| `evsu_test_phase_5_2_3_20261128_025318` | 39 | 1,432 | 2.33 MB | Test artifact |
| `evsu_test_phase_5_2_3_20261128_025012` | 39 | 1,216 | 2.33 MB | Test artifact |
| `evsu_test_phase_5_2_2_20261128_010316` | 38 | 1,062 | 2.21 MB | Test artifact |
| `evsu_test_phase_5_2_3_20261128_011900` | 39 | 1,067 | 2.33 MB | Test artifact |
| `evsu_test_phase_5_2_4_20261128_013702` | 38 | 1,056 | 2.18 MB | Test artifact |
| `evsu_test_student_delete_20261128_132548` | 38 | 1,106 | 2.18 MB | Test artifact |
| `evsu_active_verify_*` (3 DBs) | 27 each | 11 each | 1.46 MB each | Test artifacts |
| `evsu_instructor_int_*` (15 DBs) | 28 each | 13–25 each | 1.49 MB each | Test artifacts |
| `evsu_rates_test_*` (2 DBs) | 28 each | 17 / 30 | 1.49 MB each | Test artifacts |
| `evsu_verify_legacy_20261115` | 14 | 0 | 0.70 MB | Empty legacy schema copy |
| `smart_petitioned_subject_management` | 14 | 0 | 0.70 MB | Empty old project DB; not referenced by current PHP |
| `phpmyadmin` | 19 | 0 | 0.40 MB | UI state only |
| `mysql` | 30 + 1 view | ~12,573 | 6.0 MB | System privilege/help tables |
| `performance_schema` | 52 | — | 0 | System |
| `test`, `$testdb` | 0 | 0 | 0 | Empty |

Only `evsu_petition_system` holds data required by the running system. No PHP code was found that references another database; all code uses `DB_DATABASE` from `.env`. Test and empty legacy databases are excluded from the minimal backup.

## 2.3 Primary database exact row counts

All 38 tables are InnoDB. Exact total: **1,065 rows**.

| Domain | Table | Rows |
|---|---|---:|
| Accounts / auth | `users` | 16 |
| Accounts / auth | `student_otps` | 23 |
| Accounts / auth | `auth_rate_limits` | 49 |
| Accounts / auth | `role_migration_011_backup` | 1 |
| Student profiles | `students` | 3 |
| Student profiles | `student_academic_profiles` | 0 |
| Student profiles | `student_term_enrollments` | 13 |
| Student records | `student_subject_records` | 0 |
| Employee / admin | `employees` | 13 |
| Faculty | `faculty_profiles` | 5 |
| Faculty | `faculty_subjects` | 0 |
| Departments / programs | `departments` | 7 |
| Departments / programs | `programs` | 35 |
| Curriculum | `curriculums` | 0 |
| Curriculum | `curriculum_subjects` | 0 |
| Subjects / semesters | `subjects` | 56 |
| Subjects / semesters | `subject_programs` | 56 |
| Subjects / semesters | `subject_offerings` | 58 |
| Subjects / semesters | `semesters` | 10 |
| Prerequisites | `subject_prerequisites` | 0 |
| Petitions / groups | `petition_groups` | 5 |
| Petitions / groups | `petitions` | 7 |
| Petitions / groups | `petition_group_members` | 7 |
| Approvals / workflow | `petition_approvals` | 9 |
| Approvals / workflow | `petition_administrative_actions` | 2 |
| Uploaded docs | `petition_documents` | 7 |
| Uploaded docs | `academic_proofs` | 0 |
| Uploaded docs | `academic_proof_records` | 0 |
| Uploaded docs | `academic_proof_verifications` | 0 |
| Accounting | `fee_assessments` | 3 |
| Accounting | `group_assessments` | 2 |
| Accounting / payments | `payments` | 3 |
| PAOS form data | `paos_documents` | 1 |
| PAOS form data | `paos_document_versions` | 1 |
| Notifications | `notifications` | 6 |
| Settings | `system_settings` | 1 |
| Audit / versioning | `audit_logs` | 655 |
| Audit / versioning | `schema_versions` | 11 |

Domain notes:

- `users` roles: `superadmin` 1, `department_head` 2, `faculty` 5, `accounting` 2, `campus_director` 1, `vpaa` 1, `university_president` 1, plus students. All 16 users are active; 5 have `must_change_password=1`.
- Petitions: `under_review` 3, `approved` 2, `cancelled` 2. Petition groups: `cancelled` 2, `under_review` 2, `approved` 1.
- All 9 `petition_approvals` are approved; 2 administrative actions are cancellations.
- `payments` 3 rows, all `paid`, provider `manual_or`; OR references are stored in `payments.receipt_reference`, not a separate table.
- `paos_documents` status `in_progress`; 1 PAOS version and 1 distinct PDF file key.
- Curriculum/prerequisite tables exist but are empty in production. Populated examples exist only in test databases.
- Uploaded document references: `petition_documents.storage_key` 7 distinct keys; `academic_proofs.storage_key` 0; `paos_document_versions.file_key` 1. Files live in `C:\xampp\evsu_uploads`.
- PHP sessions are filesystem files, not DB rows; `.runtime\sessions` has 5 stale files and need not be restored.
- Referential-integrity spot checks found zero orphans for key parent/child relationships.

Safe date ranges (UTC):

| Table.column | Min | Max |
|---|---|---|
| `users.created_at` | 2026-10-31 18:57:02 | 2026-11-26 18:09:33 |
| `users.last_login_at` | 2026-11-19 18:34:33 | 2026-11-28 05:16:31 |
| `audit_logs.created_at` | 2026-10-31 18:57:02 | 2026-11-28 05:16:31 |
| `student_otps.created_at` | 2026-10-31 18:59:55 | 2026-11-28 05:14:34 |
| `petitions.created_at` | 2026-11-09 17:20:48 | 2026-11-26 18:23:30 |
| `payments.created_at` / `paid_at` | 2026-11-25 19:03:03 | 2026-11-26 08:36:39 |
| `paos_documents.created_at` | 2026-11-26 18:24:05 | 2026-11-26 18:24:05 |
| `schema_versions.installed_at` | 2026-10-30 18:14:04 | 2026-11-27 15:33:01 |

## 2.4 Database objects and migration state

| Object type | Primary DB finding |
|---|---|
| Base tables | 38 |
| Views | 0 |
| Triggers | 0 |
| Stored procedures | 0 |
| Stored functions | 0 |
| Events | 0 |
| Index entries | 183 |
| Primary keys | 38 |
| Unique constraints/indexes | 39 |
| Foreign keys | 62 constraints / 68 FK columns |
| CHECK constraints | 23 |

`schema_versions` contains versions `1, 2, 8, 10, 11, 12, 13, 15, 16, 17, 19`; latest applied is **19**. Migrations `020`–`022` are present as files but are **not applied** to production: `curriculum_subject_definitions` is absent, `curriculum_subjects` lacks `prerequisite_verification_status`, and `curriculums.curriculum_version` is still `VARCHAR(50)`. Do not apply them during restoration without an explicit decision.

## 2.5 `.runtime/mysql` resolved

`C:\xampp\mysql\data\` is the live datadir on port 3306. `...\ .runtime\mysql\` is a separate, stale one-off MariaDB instance configured for port 13367:

- Its `KENUO.err` shows initialization on 2026-10-13.
- Its `KENUO.pid` points to PID 21028, which is not running.
- Its databases are only `mysql`, `performance_schema`, and `test`; **no `evsu_petition_system`**.
- Last filesystem activity is 2026-10-13, about 6.5 weeks before this audit.

Conclusion: `.runtime/mysql` contains no application data and should be **excluded** from the backup.

## 2.6 Existing SQL dumps are stale

| File | Size | Last write | Assessment |
|---|---:|---|---|
| `.runtime\evsu_before_group_repair_20261122_2330.sql` | 51,674 B | 2026-11-22 23:25:54 | Stale; 22 of 38 current tables |
| `C:\Users\magla\Downloads\evsu_petition_system.sql` | 50,887 B | 2026-11-22 22:44:23 | Stale single-DB dump; 22 tables |
| `C:\Users\magla\Downloads\127_0_0_1.sql` | 96,141 B | 2026-11-22 22:44:53 | Stale multi-DB dump; 22 application tables |
| `C:\Users\magla\Downloads\127_0_0_1 (1).sql` | 96,141 B | 2026-11-22 22:45:21 | Duplicate of above |
| `C:\xampp\mysql\backup\` | — | 2019 | Datadir-style copy, not a SQL dump; not usable as logical backup |

Sixteen current tables are missing from the newest existing dump, including `paos_documents`, `paos_document_versions`, `group_assessments`, `notifications`, `system_settings`, and soft-delete tables. A fresh logical export is required.

---

# Phase 3 — Environment and configuration audit

## 3.1 Installed stack

| Component | Version / path |
|---|---|
| OS | Windows 10 Pro, version 2009, build 26300, x64 |
| XAMPP | 8.2.12, install root `C:\xampp`; control panel 3.3.0.0 |
| Apache | Apache/2.4.58 (Win64), Apache Lounge VS17, built 2023-10-18 |
| MariaDB | 10.4.32-MariaDB; client `C:\xampp\mysql\bin\mysql.exe`; dump client `C:\xampp\mysql\bin\mysqldump.exe` 10.19 |
| PHP | 8.2.12 CLI, ZTS, VC++ 2019 x64; `C:\xampp\php\php.exe` |
| phpMyAdmin | 5.2.1 bundled |
| Node.js | v26.13.1, `C:\Program Files\nodejs` |
| npm | 11.20.0 |
| Python | 3.14.6; project venv `.venv\Scripts\python.exe` with pip 26.3 |
| Git | 2.56.1.windows.1 |
| VS Code | 1.147.0, commit `8a14f0cc1b08d531eb83255ea3764ae22aa932b5` |
| Composer | Not installed / not in PATH; no root `composer.json` |
| Tesseract OCR | Not installed / not in PATH; OCR in-app is browser-side Tesseract.js via CDN |
| Poppler | `pdftoppm`/`pdftotext`/`pdfinfo` not in PATH |
| 7-Zip | `7z`/`7za` not in PATH; Windows `tar.exe` exists but provides no encryption |

Observed processes:

- `httpd.exe` listening on ports 80 and 443.
- `mysqld.exe` started with `C:\xampp\mysql\bin\my.ini`, listening on 3306.
- `php.exe -S 127.0.0.1:8099 -t C:\xampp\htdocs` development server.
- No Windows services or scheduled tasks for Apache/MariaDB/project; XAMPP modules are manually launched.

## 3.2 PHP configuration

Loaded config: `C:\xampp\php\php.ini`.

| Directive | Value |
|---|---|
| `upload_max_filesize` | 40M |
| `post_max_size` | 40M |
| `memory_limit` | 512M |
| `max_execution_time` | 120 in ini; CLI reports 0 |
| `max_input_vars` | 1000 |
| `file_uploads` | On |
| `upload_tmp_dir` | `C:\xampp\tmp` |
| `session.save_path` | `C:\xampp\tmp` |
| `error_log` | `C:\xampp\php\logs\php_error_log` |
| `log_errors` | On |
| `display_errors` | On in ini; app bootstrap sets 0 at runtime |
| `date.timezone` | `Europe/Berlin`; app overrides to UTC |

Enabled extensions: `bcmath`, `bz2`, `calendar`, `ctype`, `curl`, `dom`, `exif`, `fileinfo`, `filter`, `ftp`, `gettext`, `hash`, `iconv`, `json`, `libxml`, `mbstring`, `mysqli`, `mysqlnd`, `openssl`, `pcre`, `PDO`, `pdo_mysql`, `pdo_sqlite`, `Phar`, `random`, `readline`, `Reflection`, `session`, `SimpleXML`, `SPL`, `standard`, `tokenizer`, `xml`, `xmlreader`, `xmlwriter`, `zlib`.

Disabled but DLLs exist: `gd`, `zip`, `intl`, `sodium`, `opcache`. Xdebug is not installed in PHP, although `.vscode/launch.json` expects port 9003.

## 3.3 Apache and MariaDB config files

Safe to back up as plain config:

- `C:\xampp\properties.ini`
- `C:\xampp\xampp-control.ini`
- `C:\xampp\readme_en.txt`
- `C:\xampp\apache\conf\httpd.conf`
- `C:\xampp\apache\conf\extra\httpd-vhosts.conf`
- `C:\xampp\apache\conf\extra\httpd-ssl.conf`
- `C:\xampp\apache\conf\extra\httpd-xampp.conf`
- `C:\xampp\apache\conf\extra\httpd-proxy.conf`
- `C:\xampp\apache\conf\extra\proxy-html.conf`
- `C:\xampp\apache\conf\extra\httpd-ajp.conf`
- `C:\xampp\php\php.ini`
- `C:\xampp\mysql\bin\my.ini`
- Project `.runtime\mysql\my.ini`, `.env.example`, `.htaccess`, `.gitignore`

Non-secret observations:

- Apache `DocumentRoot` is `C:/xampp/htdocs`; project is served as a subdirectory.
- `AllowOverride All` is required for the project `.htaccess`.
- All entries in `httpd-vhosts.conf` are commented examples; there is no custom vhost.
- SSL uses default XAMPP certificate/key paths; regenerate production certificates rather than copying the private key.
- Live MariaDB uses port 3306, datadir `C:/xampp/mysql/data`, `utf8mb4`, `utf8mb4_general_ci`.
- Project `.runtime/mysql/my.ini` sets port 13367 and a datadir inside `.runtime/mysql`; no process was listening there.
- PATH contains Node, Git, Python, VS Code CLI, and the project venv, but **not** `C:\xampp\php` or `C:\xampp\mysql\bin`. Use absolute paths in restoration commands.

Sensitive config locations — do **not** copy plaintext:

- `C:\xampp\passwords.txt`
- `C:\xampp\apache\conf\ssl.key\server.key`
- Any DB/SMTP credentials in project `.env`

## 3.4 App config and integrations

- DB driver: PDO MySQL, DSN `mysql:host={DB_HOST};port={DB_PORT};dbname={DB_DATABASE};charset=utf8mb4`.
- Non-secret DB settings: `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=evsu_petition_system`.
- `DB_USERNAME`, `DB_PASSWORD`, `APP_KEY`, SMTP credentials: stored in `.env`, redacted here.
- Session: `SESSION_SECURE=0` for local HTTP; `SESSION_IDLE_SECONDS=1800`.
- Upload root: `UPLOAD_DIR=C:/xampp/evsu_uploads`, enforced outside the document root by `app/petitions.php`.
- Mail: PHPMailer 7.1.1 from `vendor/PHPMailer`, SMTP over TLS/SSL. OTP codes are 6 digits, 5-minute expiry, single-use, HMAC with `APP_KEY`, then hashed.
- Rotating `APP_KEY` invalidates pending OTPs; clear sessions or increment account `auth_version` and require re-login.
- PDF: TCPDF 6.6.2 in `vendor/tcpdf`. It works here without `gd`.
- No live external payment API. PayMongo is documented as planned only; no keys or SDK are present.
- Font Awesome CDN reference exists in a student view; no other external API config was found.

---

# Phase 4 — GitHub / Git exposure audit

| Item | Finding |
|---|---|
| Repository | `C:\xampp\htdocs\Smart_Petitioned_Subject_Management_System_EVSU-main` |
| Remote | `origin` → `https://github.com/heykeannn/SMART-PETITION.git` |
| Current branch | `master` |
| Latest local commit | `51019eea6d06d802542bd3d26a0feb3754624552`, “Checkpoint before risky system changes”, 2026-11-25 23:52:24 +0800 |
| Local tag | `database-pre-reorg-20261126` at the same commit |
| Remote heads | Only `refs/heads/main` at `4074645359f3f500f6efbb6c2f93c76a49deadcd`; no `master` head and no tags visible |
| Remote-tracking refs | None; upstream not configured |
| Local/remote relationship | Not computable from local refs; GitHub API comparison returned 404, so verify after network/authentication is available. Treat local `master` as likely unpushed/divergent. |
| HEAD tree | 228 files |
| Working tree status | 146 entries: 72 modified tracked, 19 staged renames with worktree modifications, 55 untracked entries expanding to 86 files |
| Unstaged diff | 91 files, +2,439 / −569 lines |
| Staged diff | 19 database-path renames, 0 content changes |
| Ignored files | 3,370 |
| Agent refs | Many local `refs/agents/.../checkpoints/...` commits; local-only, not branches or remote refs |

What a fresh GitHub clone would **not** restore:

- Database records.
- `.env` and local config changes.
- Uploaded petition documents and generated PAOS PDFs.
- `vendor/tcpdf`.
- All untracked PAOS/academic PHP, CSS, JS, SQL, CSV, docs, tools, and tests.
- `.runtime`, `tmp`, `PAOS.pdf`, logs, session files.
- `.venv`.
- Git checkpoint refs and uncommitted working-tree changes.

Conclusion: **do not rely on GitHub alone**. Preserve the working tree and a Git bundle separately.

---

# Phase 5 — AI/dev tooling and credentials

## 5.1 Safe preference/config paths

These can be backed up as plain config after reviewing for secrets:

- `C:\Users\magla\.claude\settings.json`
- `C:\Users\magla\.config\opencode\cli.json`
- `C:\Users\magla\.config\opencode\opencode.jsonc`
- `C:\Users\magla\.config\opencode\package.json`
- `C:\Users\magla\.codex\config.toml` (review before export; project path marked trusted)
- `C:\Users\magla\.cline\data\settings\cline_mcp_settings.json` (empty MCP map)
- `C:\Users\magla\.gemini\config\mcp_config.json` (empty)
- `C:\Users\magla\AppData\Roaming\Code\User\settings.json`
- `C:\Users\magla\AppData\Roaming\Code\User\keybindings.json`
- Project `.vscode\launch.json`, `MEMORY.md`, `docs\`

## 5.2 Sensitive paths — encrypted storage or reauthentication

| Path | Handling |
|---|---|
| Project `.env` | Store encrypted; or recreate from template and rotate DB/SMTP/`APP_KEY`. |
| `C:\Users\magla\.config\opencode\service.json` | Contains a plaintext `password` field; rotate and move to a secret manager. |
| `C:\Users\magla\.codex\auth.json` | Contains API key/token fields; reauthenticate on the new machine rather than copying. |
| `C:\Users\magla\.claude.json` and `.claude.json.backup` | User/machine identity, history, possible auth/session data; protect or reauth. |
| VS Code `globalStorage\state.vscdb` and `.backup` | Secret storage; do not copy plaintext. |
| Codex `*.sqlite`, `mcp-oauth-locks\`, `cap_sid`, `.codex-global-state.json` | Session/OAuth material; reauth preferred. |
| FreeLLMAPI `Settings\settings.dat`, `SystemAppData\Helium\User.dat*` | Binary settings; reauth preferred. |
| `C:\xampp\passwords.txt`, Apache SSL key | Do not include in portable backup. |
| All `.sql` dumps | Contain student/personal records; encrypt at rest. |

No project-level `CLAUDE.md` or `AGENTS.md` was found. `.claude\scheduled_tasks.lock` is stale lock metadata only.

## 5.3 Reinstallable Python package list

`.venv` is not required by the PHP application. If PDF/OCR analysis must be repeated, recreate it and install:

```text
flatbuffers==25.12.19
networkx==3.7
numpy==2.5.5
onnxruntime==1.32.0
packaging==26.4
pillow==13.0.0
pip==26.3
protobuf==7.36.2
psutil==7.2.2
pymupdf==2.2
pymupdf_layout==2.2
pymupdf4llm==2.2
pypdf==7.2.0
PyYAML==6.0.4
tabulate==0.10.0
```

There is no root `requirements.txt`; this list is the captured equivalent.

---

# Phase 6 — Proposed backup structure

Use an encrypted destination. `D:` has about 85.65 GiB free; `C:` has only about 2.81 GiB free.

```text
D:\WindowsResetBackup\
├── 00_README_AND_CHECKSUMS.txt
├── 01_project_working_tree\          # robocopy source, excluding .git/.venv/.runtime\mysql/tmp as desired
├── 02_git_bundle\
│   └── smart-petition-all.bundle
├── 03_database\
│   └── evsu_petition_system_YYYYMMDD_HHMMSS.sql
├── 04_private_uploads\
│   ├── *.png
│   ├── *.pdf
│   ├── paos\
│   └── backups\
├── 05_existing_snapshots\
│   └── *.sql
├── 06_environment_configs\
│   ├── xampp-properties.ini
│   ├── xampp-control.ini
│   ├── php.ini
│   ├── httpd.conf
│   ├── httpd-*.conf
│   ├── my.ini
│   └── .runtime-mysql-my.ini
├── 07_secrets_encrypted\
│   ├── dotenv.enc                    # encrypted .env
│   └── ai-tool-secrets-instructions.txt
└── 08_tooling\
    ├── vscode-extensions.txt
    └── python-packages.txt
```

---

# Phase 7 — Export commands (NOT EXECUTED)

> Review and approve before running. Replace placeholder users and paths. Use a dedicated backup/admin account: the runtime app account lacks the privileges needed for a complete `--routines --triggers --events` dump. Never put a password directly in a command line or in this report.

## 7.1 Prepare destination

```powershell
$BackupRoot = 'D:\WindowsResetBackup'
New-Item -ItemType Directory -Force -Path @(
  "$BackupRoot\01_project_working_tree",
  "$BackupRoot\02_git_bundle",
  "$BackupRoot\03_database",
  "$BackupRoot\04_private_uploads",
  "$BackupRoot\05_existing_snapshots",
  "$BackupRoot\06_environment_configs",
  "$BackupRoot\07_secrets_encrypted",
  "$BackupRoot\08_tooling"
) | Out-Null
```

## 7.2 Full database logical export — primary DB

```powershell
$BackupRoot = 'D:\WindowsResetBackup'
$Stamp = Get-Date -Format 'yyyyMMdd_HHmmss'
$Out = "$BackupRoot\03_database\evsu_petition_system_$Stamp.sql"
$BackupUser = '<backup-or-admin-user>'

# Prompt without echoing; MYSQL_PWD exists only in this PowerShell process.
$Secure = Read-Host -AsSecureString 'MariaDB backup password'
$env:MYSQL_PWD = [System.Net.NetworkCredential]::new('', $Secure).Password

& 'C:\xampp\mysql\bin\mysqldump.exe' `
  --defaults-file='C:\xampp\mysql\bin\my.ini' `
  --host=127.0.0.1 `
  --port=3306 `
  --user=$BackupUser `
  --single-transaction `
  --quick `
  --routines `
  --triggers `
  --events `
  --hex-blob `
  --default-character-set=utf8mb4 `
  --databases evsu_petition_system `
  --result-file="$Out"

$Exit = $LASTEXITCODE
Remove-Item Env:MYSQL_PWD

if ($Exit -ne 0 -or -not (Test-Path -LiteralPath $Out) -or ((Get-Item -LiteralPath $Out).Length -eq 0)) {
  throw 'Database export failed or produced an empty file. Stop here.'
}
```

`--single-transaction` gives a consistent InnoDB snapshot. Avoid DDL during the dump because MariaDB DDL is not transactional. The dump includes `CREATE DATABASE IF NOT EXISTS` and `USE` because of `--databases`; it does **not** include `DROP DATABASE`, so restore into an empty database unless you explicitly drop it after another verified backup. Do not put the migration/root account into `.env` or command history.

## 7.3 Optional test database exports

There are many leftover `evsu_test_*`, `evsu_active_verify_*`, `evsu_instructor_int_*`, and `evsu_rates_test_*` databases. They are disposable test fixtures and should be excluded from the minimal backup. If you intentionally need them, enumerate the exact names at export time and use the same `--single-transaction --quick --routines --triggers --events --hex-blob` options with a backup/admin account. Do not include `mysql`, `performance_schema`, `information_schema`, `phpmyadmin`, or empty legacy databases in the application backup.

## 7.4 Verify export contains expected objects

```powershell
$Out = 'D:\WindowsResetBackup\03_database\evsu_petition_system_YYYYMMDD_HHMMSS.sql'
Get-Item -LiteralPath $Out | Select-Object FullName,Length,LastWriteTime
Get-Content -LiteralPath $Out -TotalCount 25

$Counts = Select-String -LiteralPath $Out -Pattern '^CREATE TABLE','^CREATE VIEW','^CREATE TRIGGER','^CREATE PROCEDURE','^CREATE FUNCTION','^CREATE EVENT' |
  Group-Object { if ($_.Line -like 'CREATE TABLE*') { 'CREATE TABLE' } else { $_.Line } } |
  Select-Object Name,Count
$Counts | Format-Table -AutoSize

if (($Counts | Where-Object Name -eq 'CREATE TABLE').Count -ne 38) {
  throw 'Dump does not contain the expected 38 CREATE TABLE statements.'
}
```

Expected live baseline: 38 base tables, 1,065 exact rows, 0 views, 0 triggers, 0 routines, 0 events, latest schema version 19.

## 7.5 Working tree copy

Do **not** use `/MIR` unless the destination is a dedicated, empty backup folder.

```powershell
$Source = 'C:\xampp\htdocs\Smart_Petitioned_Subject_Management_System_EVSU-main'
$Dest   = 'D:\WindowsResetBackup\01_project_working_tree'

robocopy $Source $Dest /E /COPY:DAT /DCOPY:DAT /R:1 /W:1 `
  /XD "$Source\.git" "$Source\.venv" "$Source\.runtime\mysql" "$Source\tmp" `
  /XF "*.tmp"

if ($LASTEXITCODE -ge 8) { throw "robocopy failed with code $LASTEXITCODE" }
```

This intentionally includes `.env`; move the copied file into encrypted storage and remove it from the plain backup copy after encryption.

## 7.6 Git bundle

```powershell
$Repo = 'C:\xampp\htdocs\Smart_Petitioned_Subject_Management_System_EVSU-main'
$Out  = 'D:\WindowsResetBackup\02_git_bundle\smart-petition-all.bundle'

git -C $Repo bundle create $Out --all
if ($LASTEXITCODE -ne 0) { throw 'Git bundle failed.' }
git -C $Repo bundle verify $Out
```

## 7.7 Private uploads and existing SQL snapshots

```powershell
robocopy 'C:\xampp\evsu_uploads' 'D:\WindowsResetBackup\04_private_uploads' /E /COPY:DAT /DCOPY:DAT /R:1 /W:1
robocopy 'C:\xampp\evsu_backups' 'D:\WindowsResetBackup\05_existing_snapshots' /E /COPY:DAT /DCOPY:DAT /R:1 /W:1
```

Two files in `C:\xampp\evsu_backups` are zero bytes and should be recorded as invalid snapshots, not relied on.

## 7.8 Environment config files

```powershell
$Dest = 'D:\WindowsResetBackup\06_environment_configs'
Copy-Item 'C:\xampp\properties.ini'              "$Dest\xampp-properties.ini"
Copy-Item 'C:\xampp\xampp-control.ini'           "$Dest\xampp-control.ini"
Copy-Item 'C:\xampp\php\php.ini'                 "$Dest\php.ini"
Copy-Item 'C:\xampp\apache\conf\httpd.conf'      "$Dest\httpd.conf"
Copy-Item 'C:\xampp\apache\conf\extra\httpd-*.conf' $Dest
Copy-Item 'C:\xampp\mysql\bin\my.ini'            "$Dest\my.ini"
Copy-Item 'C:\xampp\htdocs\Smart_Petitioned_Subject_Management_System_EVSU-main\.runtime\mysql\my.ini' "$Dest\.runtime-mysql-my.ini"
```

Do not copy `C:\xampp\passwords.txt` or Apache SSL private keys into a portable archive.

## 7.9 Tooling lists

```powershell
code --list-extensions | Set-Content 'D:\WindowsResetBackup\08_tooling\vscode-extensions.txt'
& 'C:\xampp\htdocs\Smart_Petitioned_Subject_Management_System_EVSU-main\.venv\Scripts\python.exe' -m pip list --format=freeze |
  Set-Content 'D:\WindowsResetBackup\08_tooling\python-packages.txt'
```

## 7.10 Checksums

```powershell
Get-ChildItem 'D:\WindowsResetBackup' -Recurse -File |
  Get-FileHash -Algorithm SHA256 |
  Export-Csv 'D:\WindowsResetBackup\00_README_AND_CHECKSUMS.csv' -NoTypeInformation
```

Store this checksum CSV on a separate medium from the backup.

---

# Phase 8 — Restoration guide

## 8.1 Restore stack

1. Install XAMPP 8.2.12 (or compatible PHP 8.2 + MariaDB 10.4+).
2. Restore the non-secret config files from `06_environment_configs`.
3. Ensure PATH or absolute paths are used for `C:\xampp\php` and `C:\xampp\mysql\bin`.
4. Start Apache and MariaDB.
5. Set a strong local `root` password during installation; the current machine has a blank loopback root password.
6. Verify PHP extensions and upload limits match §3.2.

## 8.2 Restore project files

```powershell
$Source = 'D:\WindowsResetBackup\01_project_working_tree'
$Dest   = 'C:\xampp\htdocs\Smart_Petitioned_Subject_Management_System_EVSU-main'
robocopy $Source $Dest /E /COPY:DAT /DCOPY:DAT /R:1 /W:1
```

Restore `.env` from encrypted storage, or create it from `.env.example` and set new values privately. Generate a fresh app key if not preserving the original:

```powershell
cd $Dest
C:\xampp\php\php.exe tools/setup.php key
```

If you rotate `APP_KEY`, clear sessions or increment account `auth_version`; users and pending OTPs must reauthenticate.

## 8.3 Restore Git history and uncommitted work

Preferred: clone/check out from the bundle into a new folder, then overlay the working tree copy.

```powershell
git clone 'D:\WindowsResetBackup\02_git_bundle\smart-petition-all.bundle' `
  'C:\xampp\htdocs\Smart_Petitioned_Subject_Management_System_EVSU-main-restored'
```

If restoring into the existing folder, use `git fetch` from the bundle and check out the desired ref only after confirming no work would be overwritten. Do not use destructive reset/clean until the working tree backup is verified.

## 8.4 Restore database

The dump was created with `--databases`, so it includes `CREATE DATABASE IF NOT EXISTS` and `USE`. Restore into a clean/empty database. If tables already exist, stop and review before dropping anything.

```powershell
cmd.exe /d /s /c '"C:\xampp\mysql\bin\mysql.exe" -h 127.0.0.1 -P 3306 -u <ADMIN_USER> -p --default-character-set=utf8mb4 < "D:\WindowsResetBackup\03_database\evsu_petition_system_YYYYMMDD_HHMMSS.sql"'
```

Never use `mysql --force`. If the target DB must be replaced, take another verified backup and drop it explicitly after approval.

## 8.5 Restore uploads and PAOS files

```powershell
robocopy 'D:\WindowsResetBackup\04_private_uploads' 'C:\xampp\evsu_uploads' /E /COPY:DAT /DCOPY:DAT /R:1 /W:1
```

Confirm `UPLOAD_DIR` in `.env` points to `C:/xampp/evsu_uploads`. Preserve the `paos\` subfolder and permissions.

## 8.6 Restore dependencies

- `vendor/` is included in the working-tree copy; confirm `vendor\PHPMailer` and `vendor\tcpdf` exist.
- No Composer install is available; dependencies are vendored manually.
- If `.venv` was omitted:

```powershell
$Project = 'C:\xampp\htdocs\Smart_Petitioned_Subject_Management_System_EVSU-main'
cd $Project
py -3.14 -m venv .venv
.\.venv\Scripts\python.exe -m pip install --upgrade pip
.\.venv\Scripts\python.exe -m pip install -r 'D:\WindowsResetBackup\08_tooling\python-packages.txt'
```

## 8.7 Restore AI/dev preferences

Restore only non-secret preference files from §5.1. For §5.2, reauthenticate or import into an encrypted secret store. Do not restore plaintext `auth.json`, OAuth state, or VS Code secret storage.

VS Code extensions on the new machine:

```powershell
Get-Content 'D:\WindowsResetBackup\08_tooling\vscode-extensions.txt' |
  ForEach-Object { code --install-extension $_ }
```

## 8.8 Fresh-install alternative

Only for a genuinely empty database:

```powershell
cd 'C:\xampp\htdocs\Smart_Petitioned_Subject_Management_System_EVSU-main'
C:\xampp\php\php.exe tools/setup.php install
C:\xampp\php\php.exe tools/setup.php check
```

This uses `assets/database/schema/current_schema.sql` and inserts no records. It is **not** a restoration of live data. PAOS tables require migration `017_paos_document_registry.sql`; academic migrations `018`–`022` must be reviewed against `schema_versions` before use.

---

# Phase 9 — Verification checklist

Run after restoration, not during this audit.

## 9.1 File and Git verification

- [ ] `git status --short` shows a clean tree or only expected new-machine changes.
- [ ] `git bundle verify D:\WindowsResetBackup\02_git_bundle\smart-petition-all.bundle` succeeds.
- [ ] `vendor\PHPMailer` and `vendor\tcpdf` exist.
- [ ] `.env`, `.env.example`, `.htaccess`, `.gitignore`, `MEMORY.md`, and `PAOS.pdf` exist.
- [ ] `assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv` and template CSV exist.
- [ ] `docs\PAOS_*` and `docs\PHASE_*` exist.
- [ ] Checksum CSV from a separate medium matches restored files.

## 9.2 Database verification

```powershell
& 'C:\xampp\mysql\bin\mysql.exe' -h 127.0.0.1 -P 3306 -u '<DB_USERNAME>' -p `
  --database=evsu_petition_system `
  -e "SELECT COUNT(*) AS tables_count FROM information_schema.tables WHERE table_schema='evsu_petition_system' AND table_type='BASE TABLE'; SELECT MAX(version) AS latest_schema_version FROM schema_versions; SELECT COUNT(*) AS views FROM information_schema.views WHERE table_schema='evsu_petition_system'; SELECT COUNT(*) AS triggers FROM information_schema.triggers WHERE trigger_schema='evsu_petition_system'; SELECT COUNT(*) AS routines FROM information_schema.routines WHERE routine_schema='evsu_petition_system'; SELECT COUNT(*) AS events FROM information_schema.events WHERE event_schema='evsu_petition_system'; SELECT COUNT(*) AS foreign_keys FROM information_schema.table_constraints WHERE constraint_schema='evsu_petition_system' AND constraint_type='FOREIGN KEY';"
```

Expected: `tables_count=38`, `latest_schema_version=19`, `views=0`, `triggers=0`, `routines=0`, `events=0`, `foreign_keys=62`. Compare exact per-table counts with the Phase 2.3 baseline; total exact rows should be 1,065.

- [ ] Table count and `schema_versions` match the export baseline.
- [ ] Exact row counts from Phase 2.3 match, including 16 users, 7 petition documents, 3 payments, 1 PAOS document, and 655 audit logs.
- [ ] No views/triggers/routines/events are expected; this is normal.
- [ ] 62 foreign keys and 23 CHECK constraints are present.
- [ ] Migrations 020–022 were not applied unintentionally.

## 9.3 Application verification

```powershell
cd 'C:\xampp\htdocs\Smart_Petitioned_Subject_Management_System_EVSU-main'
C:\xampp\php\php.exe tools/setup.php check
```

- [ ] DB connection succeeds.
- [ ] Login tables are present.
- [ ] Account counts by role match expectations.
- [ ] Student email domain and OTP sender are configured.
- [ ] SMTP OTP delivery is tested separately with the configured mailbox.

## 9.4 Upload/PAOS verification

- [ ] Every `petition_documents.storage_key` resolves to a file under `C:\xampp\evsu_uploads`.
- [ ] Every `paos_document_versions.file_key` resolves under `C:\xampp\evsu_uploads\paos`.
- [ ] `hash_file('sha256', $path)` matches the DB `sha256` value for each PAOS version.
- [ ] A sample PAOS document downloads and opens.
- [ ] A sample student grade document downloads.

## 9.5 Role smoke tests

Sign in and exercise:

- [ ] Student: dashboard, apply, my petition, payment, document download.
- [ ] Department head: petition groups, approvals.
- [ ] Accounting: assessments, payment/OR record.
- [ ] Campus director, VPAA, president: approval workflow.
- [ ] Faculty: assignments.
- [ ] Superadmin: academic setup, curriculum import preview/confirm, record management.
- [ ] Employee password login and student password/OTP login.

---

# Phase 10 — Risks and unverified items

| Risk / gap | Impact | Action |
|---|---|---|
| Push state of local `master` is unverified; remote has `main`, not `master` | GitHub may not contain latest checkpoint | Verify remote after authenticated network access; keep Git bundle regardless. |
| GitHub API comparison returned 404 | Cannot prove remote commit relationship from this session | Confirm repository visibility/access and compare locally after fetching remote refs. |
| `.runtime/mysql` resolved as stale one-off datadir | 123 MiB of unnecessary backup data if included | Exclude; live DB is in `C:\xampp\mysql\data` on port 3306. |
| Existing SQL dumps cover only 22/38 tables | Restoring an old dump would lose PAOS, notifications, settings, and academic changes | Take the fresh full dump in Phase 7; retain old dumps only as audit history. |
| Production schema is at version 19; migrations 020–022 are unapplied | Applying them blindly would diverge from the restored state | Preserve the files but do not run them unless explicitly approved. |
| Curriculum/prerequisite tables are empty in production | Test databases contain the only populated examples | Do not restore test databases into production; recreate data deliberately if needed. |
| Runtime app account has limited DB privileges; root has blank loopback password | Backup with app user may miss privileged metadata; local security weakness | Use a dedicated backup/admin account for export; set a strong root password on the new machine. |
| `current_schema.sql` lacks PAOS tables | Fresh install would be incomplete | Preserve migration `017`; verify `paos_documents` in restored DB. |
| `APP_KEY` rotation | Invalidates pending OTP hashes and active sessions | Preserve `.env` encrypted or force re-login after rotation. |
| Private SQL dumps contain student data | Privacy/security risk | Encrypt at rest; restrict access; do not upload to GitHub. |
| Plaintext credentials in AI tool configs | Account takeover risk | Rotate and reauthenticate; store in secret manager. |
| C: drive has only ~2.81 GiB free | Backup may fail | Use D: or external encrypted storage. |
| No 7-Zip in PATH | No convenient password-protected archive tool | Use BitLocker/encrypted external drive or install a trusted archiver after reinstall. |
| OCR/Tesseract/Poppler missing | Browser-side OCR may depend on CDN | Verify network/CDN availability after reset; no project-local OCR binary to preserve. |
| Two zero-byte SQL snapshots in `C:\xampp\evsu_backups` | False sense of backup | Mark invalid; never rely on them. |
| `.venv` omitted from minimal backup | PDF/OCR analysis scripts would need reinstall | Keep `python-packages.txt`; recreate if needed. |

---

## Approval request

Nothing in this report has been exported, copied, archived, committed, pushed, restored, or modified. The next step requires your explicit approval of:

1. The backup scope and exclusions (especially `.venv`, `.runtime/mysql`, and `tmp`).
2. The encrypted destination location.
3. Running the exact export/copy/bundle commands in Phase 7.
4. Credential handling: rotate vs. securely preserve `.env`, SMTP, DB, and AI-tool secrets.
5. Whether test databases should be included or omitted.

After approval, execute the commands and then verify with Phase 9. Do not reset Windows until a restore test on the new/reinstalled environment succeeds.
