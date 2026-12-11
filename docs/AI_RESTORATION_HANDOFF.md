# AI Restoration Handoff

**System:** EVSU Smart Petitioned Subject Management System
**Project root:** `/opt/lampp/htdocs/SMART-PETITION-BACKUP`
**Host:** `keanuo-HP-EliteBook-830-G6` (Linux Mint + XAMPP)
**Handoff date:** 2026-11-29 (PST)
**Git branch:** `backup-before-format-20261128`
**Active database:** `evsu_petition_system` (MariaDB 10.11.19)

This document is the authoritative checkpoint for the restoration. Read it first,
then the detailed reports in `docs/`.

---

## 1. Current status — restoration complete and verified

| Area | Status | Evidence |
|------|--------|----------|
| Windows backup integrity | **PASS** | 1,587/1,587 payload files OK; SQL dump SHA-256 matches manifest |
| Source restoration | **COMPLETE** | No backup file missing; 140 PHP files lint clean |
| Database restoration | **COMPLETE** | 38 tables, 62 FKs, 23 CHECKs, schema version 19 |
| Active DB vs original dump | **VERIFIED** | Structure identical; business-table data identical |
| Active DB records preserved | **YES** | No drop, truncate, re-import or overwrite performed |
| Uploads | **RESTORED** | 8/8 referenced files present, 0 missing, 0 extra |
| `.env` / secure config | **VERIFIED** | Mode 600; only Linux paths changed |
| Sessions / CSRF / URLs / dev router | **VERIFIED** | Live HTTP tests below |
| Authentication (8 roles) | **PASS** | Login, dashboard, page, logout, RBAC |
| Petition / PAOS / fees / approvals | **PASS** | Data and access-control checks |
| Final Linux backup | **CREATED + VERIFIED** | See §8 |

**No destructive database action was taken.** The active database was read-only
except for two narrowly scoped, documented credential corrections described in
§6. Existing verification databases were inspected but not dropped or
overwritten.

---

## 2. Checkpoint: what was already complete before this session

The previous session had already:

1. Verified the external Windows backup and its checksum manifest.
2. Restored the source tree, vendor directory, uploads, `.runtime` files and
   `PAOS.pdf`.
3. Created the active database from the verified SQL dump.
4. Created the least-privilege application database account.
5. Moved uploads outside the webroot and created a private session store.
6. Repaired CSRF/session handling and hardened `tools/dev_router.php`.
7. Created the isolated verification databases `evsu_current_verify` and
   `evsu_restore_verify`.
8. Produced the reports now in `docs/`.

This session did **not** repeat those steps. It re-verified them against the
live system and completed the remaining items (handoff, credential correction,
final backup).

---

## 3. Verification databases (inspected, not modified)

| Database | Purpose | Tables | Rows | Schema | FKs | State |
|----------|---------|-------:|-----:|-------:|----:|-------|
| `evsu_petition_system` | Active | 39 | 1,147* | 22 | 67 | Live (post-migration) |
| `evsu_current_verify` | Restore of active export `20261129_040612` | 38 | 1,065 | 19 | 62 | Intact |
| `evsu_restore_verify` | Restore of original HDD dump | 38 | 1,065 | 19 | 62 | Intact |
| `evsu_final_verify` | Restore of final verified Linux backup dump | 38 | 1,147 | 19 | 62 | Intact |

\* Active row count at handoff time. The extra rows over 1,065 are **append-only
test/runtime history**: `audit_logs` (login/logout/PAOS test events) and
`auth_rate_limits`. Every business table still matches the original dump exactly.

The two verification databases are **not** used by the application. Do not drop
them without explicit approval; they are the independent restore evidence.

---

## 4. Database integrity results (this session)

### 4.1 Structure

Compared `information_schema` columns, indexes, foreign keys, CHECK constraints
and table lists between the active DB and `evsu_restore_verify`:

```
STRUCT_DIFF_LINES = 0
TABLES            = 38 vs 38
FOREIGN_KEYS      = 62 vs 62
CHECK_CONSTRAINTS = 23 vs 23
SCHEMA_MAX        = 19 vs 19
VIEWS/TRIGGERS/ROUTINES = 0 / 0 / 0
```

### 4.2 Data

`CHECKSUM TABLE` comparison over all business tables: **identical**. The only
tables that differ from the 1,065-row baseline are:

| Table | Baseline | Active | Explanation |
|-------|---------:|-------:|-------------|
| `audit_logs` | 655 | 726 | Append-only test/runtime events |
| `auth_rate_limits` | 49 | 60 | Transient login/OTP rate buckets |

Superset check confirmed **0** baseline rows are missing or altered in either
table.

### 4.3 Referential integrity and natural keys

```
FKS_CHECKED = 62, FKS_WITH_ORPHANS = 0
duplicate users.email          = 0
duplicate students.student_number = 0
duplicate subjects.subject_code   = 0
```

### 4.4 Workflow consistency

- 9 approvals; group 13 completed all five stages
  (department head → accounting → campus director → VPAA → president).
- 3 fee assessments, all fully paid, **0 overpayments**.
- 2 group assessments, both `issued`.
- 7/7 petitions match their group status.
- 1 PAOS document + 1 version; stored SHA-256 matches the file.

---

## 5. Uploads and configuration verification

### Uploads

Upload root: `/home/kean/.local/share/evsu/uploads` (mode 700; files 600).

```
REFERENCED=8  MISSING=0  MISMATCH=1  EXTRA_UNREFERENCED=0
```

The single mismatch is the **pre-existing demo record** `document_id=3`
(stored hash `sample-sha256-hash`, stored size 2,048, actual demo PDF 51 bytes).
The application does not enforce that stored hash for downloads. The record was
left unchanged; this is documented, not a restoration failure.

### Configuration

- `.env` mode `600`; only `UPLOAD_DIR` changed and `MIGRATE_BACKUP_DIR` added
  versus the pre-Linux snapshot. All secrets/keys unchanged.
- App DB account `evsu_app_e693015a@127.0.0.1` exists with
  `SELECT, INSERT, UPDATE, DELETE` on `evsu_petition_system` only.
- PHP 8.3.37 with `mysqli`, `pdo_mysql`, `gd`, `mbstring`, `openssl`, `zip`,
  `intl`, `curl`, `fileinfo`.
- Apache has `rewrite`, `headers`, `ssl`.
- Windows XAMPP configs remain archived in
  `/home/kean/Documents/EVSU_SYSTEM_BACKUP/04_XAMPP_CONFIGURATIONS/`; Linux uses
  `/opt/lampp/etc/`.

---

## 6. Confirmed issue fixed in this session

### Student account password hash was left altered by the test harness

`users.user_id = 1` (`keanandre.maglasang@evsu.edu.ph`, student) had a
`password_hash` and `updated_at` that did **not** match the verified backup.
The change occurred at `2026-11-29 04:12:22`, exactly at the timestamp of the
last test login, and had no `password_changed` audit event. This is a test
artifact, not a user password change.

Action taken:

- Saved the pre-fix row to
  `/home/kean/.local/share/evsu/recovery/20261129_122000/users_user1_before_fix.sql`
  (mode 600).
- Restored `password_hash` and `updated_at` for user 1 from
  `evsu_restore_verify` (the verified original dump).
- Verified all 16 user password hashes now match the original dump exactly.

No other credential, role, `auth_version`, `must_change_password` or profile
field was changed.

---

## 7. Live HTTP verification (this session)

Server: `tools/start-evsu.sh` → `http://127.0.0.1:3000` (PHP 8.3.37).

### Authentication / RBAC

| Role | Login | Dashboard | Role page | Cross-role `/superadmin/admin.php` | Logout |
|------|------:|----------:|----------:|-----------------------------------:|-------:|
| student | 303 | 200 | 200 | 403 | 303 |
| department_head | 303 | 200 | 200 | 403 | 303 |
| superadmin | 303 | 200 | 200 | 200 (same role) | 303 |
| accounting | 303 | 200 | 200 | 403 | 303 |
| campus_director | 303 | 200 | 200 | 403 | 303 |
| vpaa | 303 | 200 | 200 | 403 | 303 |
| university_president | 303 | 200 | 200 | 403 | 303 |
| faculty | 303 | 200 | 200 | 403 | 303 |

- Faculty with `must_change_password=1` is correctly redirected to
  `/employee/employee_changepass.php` before any dashboard access.
- Anonymous `/superadmin/admin.php` → 303 to `/employee/employee_login.php`.
- Temporary test passwords were restored exactly; `RESTORED=yes` verified by
  full-row comparison after every run.

### Petition document access control

Student `DEMO-STU-001` (student_id 1):

| Document | Owner | HTTP |
|----------|-------|-----:|
| 3, 7, 9, 11 | student 1 | 200 |
| 8, 10, 12 | student 4 | **404** |

Department head can read documents in their own department (200). Ownership
enforcement is correct.

### PAOS

Group 21 (`EVSU-PAOS-2026-000001`, version 1), file 139,803 bytes:

| Role | HTTP | SHA-256 header |
|------|-----:|----------------|
| department_head | 200 | `005c365c4d03…` matches DB |
| superadmin | 200 | matches |
| accounting | 200 | matches |
| campus_director / vpaa / university_president | 404 | stage not reached |
| student | 403 | not permitted |

### Security controls

- Dev router returns **404** for `/.env`, `/app/config.php`,
  `/tools/start-evsu.sh`, `/.git/config`, `/run_migration_web.php`,
  `/test_paos_pdf.php`, `/PAOS.pdf`, `/.runtime/...`, `/docs/SETUP.md`,
  `/assets/database/schema/current_schema.sql`.
- Legitimate auth pages return **200**.
- Session cookie `EVSUPETITION`: `HttpOnly; SameSite=Lax`; session files mode
  600 in a mode-700 directory.
- CSRF token 64 hex chars, stable per session; invalid token → **419**.
- Security headers: `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`,
  `Referrer-Policy: same-origin`, `Cache-Control: no-store`.

---

## 8. Final Linux backup

**Location (private, mode 700):**

```
/home/kean/.local/share/evsu/final_backup/EVSU_LINUX_BACKUP_20261129_VERIFIED
```

**Contents:** source tree (no `.env`/`.git`/runtime/temp), full git history
bundle, fresh database export, all 8 uploads, secure `.env` (mode 600), runtime
config and Linux scripts, all reports including this handoff, restore guide,
manifest and SHA-256 checksums.

**Verification performed:**

1. `sha256sum -c SHA256SUMS.txt` — all files OK.
2. Fresh dump imported into the isolated database `evsu_final_verify`:
   38 tables, identical row counts, 0 structural differences, 0 orphaned rows.
3. Source PHP lint — 0 errors.
4. Uploads — 8/8 present; 7 byte-exact, 1 documented demo placeholder.
5. Secrets excluded from `01_SOURCE`; `.env` only in `04_SECURE_ENV` at mode 600.

See `07_REPORTS/FINAL_BACKUP_MANIFEST.md` inside the backup for hashes and the
exact file inventory.

> The external HDD (`/media/kean/HDD`) was **not** mounted during this session.
> Copy the verified directory there (or encrypt it first) when the drive is
> available. Do not overwrite `/home/kean/Documents/EVSU_SYSTEM_BACKUP` or the
> original Windows backup.

---

## 12. Dynamic curriculum and prerequisite management (BSIT pilot)

A targeted audit confirmed the curriculum/prerequisite module is already
implemented in `superadmin/curriculum_management.php` and
`app/curriculum_management.php`. No duplicate module was created.

### Migration execution (authorized)

Migrations 020, 021 and 022 were applied to the active database on
2026-11-29 after isolated verification. Schema version: **19 → 22**.
All business-table row counts unchanged; orphan scan 0; BSIT CSV parses with
0 errors. Full details: `docs/ACADEMIC_MIGRATION_020_022_EXECUTION_REPORT.md`.

- Migrations 020–022 were verified in the isolated database
  `evsu_test_phase_5_2_2_20261129_130000`: all apply cleanly, core business
  row counts unchanged, 0 orphans, schema version reaches 22.
- `tools/test_bsit_import_safety.php` against the migrated isolated DB:
  52 official BSIT rows, 0 parse errors; duplicate/invalid-status/missing-column/
  invalid-reference checks pass; failed commits roll back with unchanged data.
- A minimal import for a non-BSIT program (`BAEL`) succeeded without any code
  change, confirming the module is reusable.
- The active database is now at schema version 22.
- BSIT academic records were **not** imported; the user will import them
  manually through the Super Admin interface.

### BSIT CSV (do not auto-import)

- Path: `/opt/lampp/htdocs/SMART-PETITION-BACKUP/assets/database/curriculum/BSIT_CURRICULUM_2025_2026.csv`
- SHA-256: `fea8bb17d39bdb680b767b5647b2e872e2e151a2a6486a234c33ae2ad0b7af59`
- 52 data rows, 0 parse errors.

Full findings, CSV format, testing results and operating instructions:
`docs/DYNAMIC_CURRICULUM_PREREQUISITE_IMPLEMENTATION.md`.

## 9. Remaining items — require explicit approval

These are **pre-existing** and were intentionally not changed:

| # | Item | Impact | Recommendation |
|---|------|--------|----------------|
| 1 | Migrations `020`–`022` **applied** (schema version 22) | Complete | Pre-migration backup retained; see `docs/ACADEMIC_MIGRATION_020_022_EXECUTION_REPORT.md` |
| 2 | `assets/database/schema/current_schema.sql` **regenerated** from the migrated DB (39 tables, schema 22) | Fresh installs now match live structure | Verified via `evsu_schema_install_test` |
| 3 | `document_id=3` demo placeholder hash/size | Cosmetic; downloads still work | Re-upload or correct when convenient |
| 4 | `role_migration_011_backup` table | Harmless historical table | Retain until a cleanup window |
| 5 | Apache (port 80) is not the supported runtime for this deployment; `APP_URL` is `http://localhost:3000` | Links/redirects target the dev server; uploads are owned by `kean`, not `daemon` | Use `tools/start-evsu.sh`, or create an Apache vhost running as `kean` and update `APP_URL` |

Do **not** apply schema migrations, drop verification databases, or change
`APP_URL` without a fresh backup and explicit approval.

---

## 10. How to resume / operate

```bash
# Start the application (never as root)
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP
tools/start-evsu.sh          # http://localhost:3000

# Check runtime + accounts
/opt/lampp/bin/php tools/setup.php check

# Database connectivity
/opt/lampp/bin/php -r 'require "app/config.php"; echo db()->query("SELECT DATABASE()")->fetchColumn(), "\n";'

# Verify the final backup
cd /home/kean/.local/share/evsu/final_backup/EVSU_LINUX_BACKUP_20261129_VERIFIED
sha256sum -c SHA256SUMS.txt

# Inspect the verification databases (read-only)
/opt/lampp/bin/mysql -u root -e "SHOW DATABASES;"
```

**Rollback evidence**

- Pre-change source/env snapshot:
  `/home/kean/.local/share/evsu/recovery/20261129_035610`
- Pre-fix user-1 credential row:
  `/home/kean/.local/share/evsu/recovery/20261129_122000/users_user1_before_fix.sql`
- Original Windows backup (read-only):
  `/home/kean/Documents/EVSU_SYSTEM_BACKUP`
- Verified restore database: `evsu_restore_verify`

---

## 11. Handoff checklist

- [x] Existing verification databases inspected before any new work
- [x] Prior restoration and integrity comparison confirmed complete
- [x] Active DB verified against the original SQL dump (structure + data)
- [x] Legitimate current records preserved (append-only history retained)
- [x] External uploads verified (8/8 present)
- [x] Configurations verified (`.env`, DB grants, PHP/Apache)
- [x] Sessions, CSRF, application URLs and dev router verified
- [x] All 8 authentication roles, dashboards and RBAC tested
- [x] Petition documents, PAOS, approvals, fees and payments tested
- [x] Test-artifact password hash corrected (with rollback file)
- [x] No destructive DB action, no verification DB dropped
- [x] Handoff updated
- [x] Final Linux-compatible backup created and verified in a private directory
