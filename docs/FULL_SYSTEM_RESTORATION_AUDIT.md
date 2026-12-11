# Full System Restoration Audit

**System:** EVSU Smart Petitioned Subject Management System
**Host:** `keanuo-HP-EliteBook-830-G6` (Linux Mint)
**Audit date:** 2026-11-29 (PST)
**Auditor:** OpenCode automated restoration session
**Project root:** `/opt/lampp/htdocs/SMART-PETITION-BACKUP`
**Git branch:** `backup-before-format-20261128`

---

## 1. Executive summary

The system was restored from the verified Windows backup
(`EVSU_SYSTEM_BACKUP`) into a Linux/XAMPP runtime without losing records and
without regressing security. All source, database, uploads, runtime and
authentication paths were verified.

| Area | Result |
|------|--------|
| Backup payload integrity | **1,587 / 1,587 files OK**, 0 mismatches, 0 missing |
| Source restoration | Complete; active source is authoritative and newer than backup |
| Database restoration | 38 tables, 1,065 rows, schema version 19 — verified in isolation |
| Uploads | 8 files restored; 7/8 byte-exact vs DB, 1 pre-existing demo placeholder |
| Application DB connectivity | Fixed and verified through the app's own PDO config |
| Authentication (8 roles) | Student, employee, faculty, superadmin — all pass |
| Role-based access control | Correct (403 on cross-role access) |
| CSRF / session handling | Repaired and verified |
| Dev-router file blocking | Hardened; sensitive files return 404 |
| Functional workflows | Approvals, fees, payments, PAOS, notifications, audit — consistent |

**No data was dropped, truncated, replaced or re-imported into the active
database.** The original HDD backup was never modified.

---

## 2. Environment

| Item | Value |
|------|-------|
| OS | Linux Mint (internal disk `sda2`, ext4) |
| XAMPP | `/opt/lampp` |
| MariaDB | 10.11.19-MariaDB |
| PHP (CLI/Web) | 8.3.37 |
| Apache | `/opt/lampp/bin/httpd` (ports 80/443) |
| Dev server | PHP built-in server `127.0.0.1:3000` |
| DB name | `evsu_petition_system` |
| DB charset/collation | `utf8mb4` / `utf8mb4_unicode_ci` |

Required PHP extensions present: `mysqli`, `pdo_mysql`, `gd`, `mbstring`,
`openssl`, `zip`, `intl`, `curl`.

---

## 3. Backup verification (Phase 1)

- External backup mounted read-only at `/media/kean/HDD/EVSU_SYSTEM_BACKUP`.
- Local verified copy: `/home/kean/Documents/EVSU_SYSTEM_BACKUP`.
- Full payload checksum comparison: **1,587/1,587 OK, 0 mismatches, 0 missing**.
- SQL dump SHA-256:
  `e07e71087ce7febaa875d0a65d4b6344250b0ba24b45731b93c203119b8ac65b`
- Encrypted Windows env (`dotenv.enc`) SHA-256:
  `569edf4a9db1cd36f36c735316218c60ab10fba9b52e3c0b76b4e65d9394ca75`

Dump inspection: 38 tables, 29 data tables, 62 foreign keys, 23 CHECK
constraints, no views/triggers/routines/events, no `DEFINER`, no
`DROP DATABASE`; per-table `DROP TABLE IF EXISTS` present.

---

## 4. Source restoration

- Active tree differs from backup only by CRLF→LF conversions (11 files) and a
  re-packed `.git`; no filename case collisions; all static includes resolve.
- PHP lint: **0 errors across 140 files** (vendor excluded).
- Missing ignored files restored from the verified backup (hashes match):
  - `.runtime/configure_login_database.php`
  - `.runtime/evsu_before_group_repair_20261122_2330.sql`
  - `PAOS.pdf`
- A pre-change recovery snapshot was created at
  `/home/kean/.local/share/evsu/recovery/20261129_035610` containing
  `project/`, `project-history.bundle`, `env/env.current` (mode 600) and
  `SHA256SUMS.txt`.

---

## 5. Database restoration

Restoration was performed in **isolated databases only**; the active database
was never modified.

| Check | Active DB | Isolated restore of HDD dump |
|-------|-----------|------------------------------|
| Base tables | 38 | 38 |
| Views / triggers / routines | 0 / 0 / 0 | 0 / 0 / 0 |
| Foreign keys | 62 | 62 |
| CHECK constraints | 23 | 23 |
| Schema version | 19 | 19 |
| Total rows | 1,065 | 1,065 |
| Structural diffs | — | **0** |
| Orphaned rows across 62 FKs | **0** | **0** |

The current active database was also exported and re-imported into a scratch
database: 0 structural differences and identical 1,065 rows. Details in
`DATABASE_RESTORATION_VERIFICATION.md`.

**Conclusion:** the active database is intact and matches the verified backup
exactly. No re-import was necessary.

---

## 6. Application database connectivity

- The `.env` application account (`evsu_app_*@127.0.0.1`) did not exist on the
  fresh MariaDB instance (error 1045).
- The account was created and granted `SELECT, INSERT, UPDATE, DELETE` on
  `evsu_petition_system` only, using the existing `.env` password without
  printing it.
- Verified through the app's own `db()` function:
  `CONNECTED=yes`, `SERVER_VERSION=10.11.19-MariaDB`,
  `DATABASE=evsu_petition_system`.

---

## 7. Runtime and uploads

- Upload root moved outside the webroot to
  `/home/kean/.local/share/evsu/uploads` (mode 600 files).
- `MIGRATE_BACKUP_DIR=/home/kean/.local/share/evsu/migration_backups` added.
- `.env` remains mode `600`; pre-change copy preserved at
  `/home/kean/.local/share/evsu/recovery/20261129_035610/env/env.pre-linux-fix.20261129_035706`.
- 8 upload files restored (7 petition documents + 1 PAOS PDF).

Upload integrity vs database:

- 7 of 8 files match both size and SHA-256.
- 1 mismatch is a **pre-existing demo record** (`document_id=3`) whose stored
  `sha256` is the literal placeholder `sample-sha256-hash` and whose stored
  size (2,048) does not match the 51-byte demo file. The application does not
  enforce this stored hash on download, so it does not break functionality.
  The original record was left untouched.

---

## 8. Security

- Dev router (`tools/dev_router.php`) hardened to mirror Apache `.htaccess`:
  `.env*`, `app/`, `tools/`, `tests/`, `vendor/`, `storage/`, `tmp/`, dotfiles,
  `PAOS.pdf`, migration scripts, and archive/SQL/MD/log extensions all return
  **404**.
- Legitimate authentication endpoints under `student/` and `employee/` remain
  reachable (200).
- Session cookie `EVSUPETITION` set with `HttpOnly; SameSite=Lax`.
- CSRF token stable across requests; invalid tokens return **419**.
- Session files stored in a private directory with mode `600`.
- No `chmod 777`, no root web server, no disabled CSRF.

---

## 9. Findings and recommendations

1. **Schema drift (pre-existing, latent).** Migration files `020`, `021`, `022`
   exist but are not recorded in `schema_versions` (max = 19). The live DB lacks
   `petitions.curriculum_subject_id`, `petition_groups.curriculum_subject_id`
   and `curriculum_subject_definitions`. `app/petitions.php` writes
   `curriculum_subject_id` unconditionally, but the path is currently
   unreachable because curriculum/enrollment data is empty. **Recommendation:**
   apply migrations 020–022 only after explicit approval and a fresh backup.
2. **Stale `assets/database/schema/current_schema.sql`.** It defines 28 tables
   vs the live 38 and lacks `students.is_deleted` and PAOS/curriculum tables.
   Fresh installs from this file fail. **Recommendation:** restore from the SQL
   dump (authoritative), or regenerate `current_schema.sql` after migration.
3. **Demo document placeholder.** `document_id=3` has a fake hash/size.
   **Recommendation:** re-upload or correct when convenient; not blocking.
4. **Leftover `role_migration_011_backup` table** exists in the dump.
   **Recommendation:** retain until a cleanup window; it is harmless.

---

## 10. Conclusion

The system is fully restored and operational on Linux. Records are intact,
security controls are enforced, and the active database matches the verified
Windows backup. The remaining items are documented, non-blocking, and require
explicit approval before any schema change.
