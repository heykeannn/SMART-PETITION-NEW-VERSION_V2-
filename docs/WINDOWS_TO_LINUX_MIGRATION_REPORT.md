# Windows to Linux Migration Report

**System:** EVSU Smart Petitioned Subject Management System
**Migration date:** 2026-11-29 (PST)
**Source platform:** Windows + XAMPP (`C:/xampp/…`)
**Target platform:** Linux Mint + XAMPP (`/opt/lampp/…`)

---

## 1. Summary

The application, database and uploads were migrated from the Windows backup to
Linux without data loss. The migration required path changes, a private upload
root, a new database account, session-store relocation, and a Linux dev-server
launcher. Business logic, UI and architecture were preserved.

---

## 2. Path mapping

| Purpose | Windows | Linux |
|---------|---------|-------|
| Web root | `C:/xampp/htdocs/SMART-PETITION-BACKUP` | `/opt/lampp/htdocs/SMART-PETITION-BACKUP` |
| XAMPP base | `C:/xampp` | `/opt/lampp` |
| MySQL data | `C:/xampp/mysql/data` | `/opt/lampp/var/mysql` |
| Uploads | `C:/xampp/evsu_uploads` | `/home/kean/.local/share/evsu/uploads` |
| Backups | `C:/xampp/evsu_backups` | `/home/kean/.local/share/evsu/migration_backups` |

The upload root was intentionally moved **outside the webroot** and made
writable only by `kean` (files mode `600`, directory `700`).

---

## 3. Environment changes (`.env`)

Only these non-secret values were changed; credentials were preserved.

| Key | Before | After |
|-----|--------|-------|
| `UPLOAD_DIR` | `C:/xampp/evsu_uploads` | `/home/kean/.local/share/evsu/uploads` |
| `MIGRATE_BACKUP_DIR` | *(unset)* | `/home/kean/.local/share/evsu/migration_backups` |

Unchanged and verified: `APP_ENV=local`, `APP_URL=http://localhost:3000`,
`DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=evsu_petition_system`,
`SESSION_SECURE=0`, `SESSION_IDLE_SECONDS=1800`,
`STUDENT_EMAIL_DOMAINS=evsu.edu.ph`. `APP_KEY`, DB and SMTP secrets were not
printed or altered. `.env` remains mode `600`.

The Windows `dotenv.enc` (DPAPI) cannot be assumed decryptable on Linux, so the
working `.env` was preserved rather than replaced.

---

## 4. Line endings

11 source files differed from the backup only by CRLF→LF conversion. No content
changes were introduced; all PHP files pass `php -l` (0 errors / 140 files).

---

## 5. Database account

On the fresh MariaDB instance the application account (`evsu_app_*@127.0.0.1`)
did not exist (error 1045). It was created with the existing `.env` password
(never printed) and granted only:

```sql
GRANT SELECT, INSERT, UPDATE, DELETE ON `evsu_petition_system`.* TO 'evsu_app_*'@'127.0.0.1';
```

Login was verified over TCP through the application's own PDO config.

---

## 6. Session handling

- `/opt/lampp/temp` is `daemon:daemon 700` and not writable by `kean`, so the
  default PHP session path failed.
- A private session store `/home/kean/.local/share/evsu/sessions` (mode `700`)
  is used via `session.save_path`.
- Verified: cookie `EVSUPETITION` with `HttpOnly; SameSite=Lax`; session files
  created with mode `600`; CSRF token stable across requests.

---

## 7. Development runtime

- The PHP built-in server runs as `kean` on `127.0.0.1:3000` via
  `tools/start-evsu.sh` (refuses root, validates upload dir, sets private
  session dir).
- `tools/dev_router.php` blocks sensitive paths and serves legitimate routes.
- Apache/XAMPP on ports 80/443 is available for production-style testing.

---

## 8. Files restored from backup (ignored/missing)

| File | Reason |
|------|--------|
| `.runtime/configure_login_database.php` | ignored, missing in active tree |
| `.runtime/evsu_before_group_repair_20261122_2330.sql` | ignored, missing |
| `PAOS.pdf` | ignored, missing |

All three hashes match the verified backup.

---

## 9. Platform-specific findings

1. **Case sensitivity:** no filename case collisions were found; all static
   includes resolve on Linux.
2. **DPAPI env:** not portable; working `.env` retained.
3. **Temp dir permissions:** replaced with a private session store.
4. **Upload path:** replaced with a private, outside-webroot path.
5. **Schema drift:** migrations 020–022 are unapplied (pre-existing on both
   platforms). See `DATABASE_RESTORATION_VERIFICATION.md` §11.
6. **Stale `current_schema.sql`:** fresh installs from it fail; restore from the
   SQL dump instead.

---

## 10. Rollback

A full pre-change snapshot exists at
`/home/kean/.local/share/evsu/recovery/20261129_035610` (`project/`,
`project-history.bundle`, `env/env.current`, `SHA256SUMS.txt`). The original
Windows backup remains untouched and read-only.

---

## 11. Conclusion

The migration is complete and verified. The application runs correctly on
Linux, uses private storage for uploads and sessions, and connects to the
database with a least-privilege account. No records were lost.
