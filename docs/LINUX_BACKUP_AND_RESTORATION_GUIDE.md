# Linux Backup and Restoration Guide

**System:** EVSU Smart Petitioned Subject Management System
**Platform:** Linux Mint + XAMPP
**Guide date:** 2026-11-29

---

## 1. Purpose

This guide explains how to create, verify, encrypt and restore a complete
Linux-compatible backup of the system. It covers source code, database, uploads,
secure environment, runtime configuration, scripts and reports.

---

## 2. Prerequisites

- Linux with XAMPP at `/opt/lampp` (MariaDB + PHP 8.3).
- `tar`, `sha256sum`, `rsync`, `gpg` (all standard).
- Read/write access to the destination (e.g. `/media/kean/HDD`).
- The `.env` file (mode `600`) with valid `DB_*` credentials.
- Do **not** run the web server as root.

---

## 3. Backup layout

```
EVSU_LINUX_BACKUP_YYYYMMDD/
├── 00_README_FIRST.md
├── 01_SOURCE/
│   ├── SMART-PETITION-BACKUP/      # application source (no secrets)
│   └── project-history.bundle      # full git history
├── 02_DATABASE_EXPORT/
│   ├── evsu_petition_system_<ts>.sql
│   └── evsu_petition_system_<ts>.sql.sha256
├── 03_EXTERNAL_UPLOADS/            # petition docs + paos/
│   └── SHA256SUMS.txt
├── 04_SECURE_ENV/
│   ├── .env                        # mode 600 — SENSITIVE
│   ├── .env.sha256
│   └── README_SECURITY.md
├── 05_RUNTIME_CONFIG/
│   ├── start-evsu.sh
│   ├── dev_router.php
│   ├── apache-vhost-example.conf
│   └── php-runtime-notes.md
├── 06_LINUX_SCRIPTS/
│   ├── restore-linux.sh
│   ├── verify-backup.sh
│   └── encrypt-backup.sh
├── 07_REPORTS/                     # the six audit/migration reports
├── 08_RESTORATION_GUIDE/
│   └── RESTORE_GUIDE.md
├── BACKUP_MANIFEST.md
└── SHA256SUMS.txt
```

---

## 4. Create a backup

### 4.1 Database export (safe, non-destructive)

```bash
TS=$(date +%Y%m%d_%H%M%S)
OUT="/path/to/backup/02_DATABASE_EXPORT/evsu_petition_system_${TS}.sql"
/opt/lampp/bin/mysqldump \
  --protocol=socket -S /opt/lampp/var/mysql/mysql.sock -u root \
  --single-transaction --quick --routines --triggers --events --hex-blob \
  --default-character-set=utf8mb4 --databases evsu_petition_system > "$OUT"
sha256sum "$OUT" > "$OUT.sha256"
```

`--single-transaction` keeps InnoDB consistent without locking writes.

### 4.2 Source, uploads, env

```bash
rsync -a --exclude='.git' --exclude='.env*' --exclude='.runtime' \
      --exclude='storage' --exclude='uploads' --exclude='tmp' \
      /opt/lampp/htdocs/SMART-PETITION-BACKUP/ \
      /path/to/backup/01_SOURCE/SMART-PETITION-BACKUP/

git -C /opt/lampp/htdocs/SMART-PETITION-BACKUP bundle create \
    /path/to/backup/01_SOURCE/project-history.bundle --all

rsync -a /home/kean/.local/share/evsu/uploads/ \
      /path/to/backup/03_EXTERNAL_UPLOADS/

install -m 600 /opt/lampp/htdocs/SMART-PETITION-BACKUP/.env \
      /path/to/backup/04_SECURE_ENV/.env
```

### 4.3 Manifest

```bash
cd /path/to/backup/EVSU_LINUX_BACKUP_YYYYMMDD
find . -type f ! -name SHA256SUMS.txt -print0 \
  | sort -z | xargs -0 sha256sum > SHA256SUMS.txt
```

---

## 5. Verify a backup

```bash
cd /path/to/backup/EVSU_LINUX_BACKUP_YYYYMMDD
sha256sum -c SHA256SUMS.txt
```

Expected: every line ends with `OK`, zero `FAILED`.

Restore-test the SQL dump into a scratch database (never the active one):

```bash
M="/opt/lampp/bin/mysql --protocol=socket -S /opt/lampp/var/mysql/mysql.sock -u root"
$M -e "DROP DATABASE IF EXISTS evsu_restore_test;
       CREATE DATABASE evsu_restore_test
       CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
sed -E '/^CREATE DATABASE|^USE |^DROP DATABASE/d' \
   02_DATABASE_EXPORT/evsu_petition_system_*.sql | $M evsu_restore_test
```

Then compare table counts and row totals against the active DB.

---

## 6. Encryption (portable, password-based, local-only)

The archive is encrypted with GPG symmetric AES-256. **The passphrase is entered
only by you, in your own terminal. It is never stored in a file or passed on the
command line.**

```bash
cd /path/to/backup
tar -czf EVSU_LINUX_BACKUP_YYYYMMDD.tar.gz EVSU_LINUX_BACKUP_YYYYMMDD
gpg --symmetric --cipher-algo AES256 --s2k-digest-algo SHA512 \
    --output EVSU_LINUX_BACKUP_YYYYMMDD.tar.gz.gpg \
    EVSU_LINUX_BACKUP_YYYYMMDD.tar.gz
sha256sum EVSU_LINUX_BACKUP_YYYYMMDD.tar.gz.gpg \
    > EVSU_LINUX_BACKUP_YYYYMMDD.tar.gz.gpg.sha256
shred -u EVSU_LINUX_BACKUP_YYYYMMDD.tar.gz   # remove the plaintext archive
```

Or simply run the bundled `06_LINUX_SCRIPTS/encrypt-backup.sh`, which prompts for
the passphrase locally.

Decrypt:

```bash
gpg --output EVSU_LINUX_BACKUP_YYYYMMDD.tar.gz --decrypt \
    EVSU_LINUX_BACKUP_YYYYMMDD.tar.gz.gpg
tar -xzf EVSU_LINUX_BACKUP_YYYYMMDD.tar.gz
```

> Keep the passphrase somewhere safe and offline. Losing it makes the backup
> unrecoverable.

---

## 7. Restore on a new Linux machine

1. Install XAMPP at `/opt/lampp`; start MariaDB.
2. Copy the project to `/opt/lampp/htdocs/SMART-PETITION-BACKUP`.
3. Create the database and import the dump:
   ```bash
   M="/opt/lampp/bin/mysql --protocol=socket -S /opt/lampp/var/mysql/mysql.sock -u root"
   $M -e "CREATE DATABASE IF NOT EXISTS evsu_petition_system
          CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   $M evsu_petition_system < 02_DATABASE_EXPORT/evsu_petition_system_*.sql
   ```
4. Create the app DB user and grant least privilege (use the password from
   `.env`; do not echo it):
   ```sql
   CREATE USER 'evsu_app_...'@'127.0.0.1' IDENTIFIED BY '<from .env>';
   GRANT SELECT, INSERT, UPDATE, DELETE ON `evsu_petition_system`.*
     TO 'evsu_app_...'@'127.0.0.1';
   FLUSH PRIVILEGES;
   ```
5. Place `.env` at the project root with mode `600`.
6. Restore uploads to `UPLOAD_DIR` (default
   `/home/<user>/.local/share/evsu/uploads`) with mode `600`.
7. Create the private session dir (`700`) and run `tools/start-evsu.sh`.
8. Verify with `tools/setup.php check` and log in as each role.

---

## 8. Restore the git history

```bash
cd /opt/lampp/htdocs/SMART-PETITION-BACKUP
git bundle verify /path/to/01_SOURCE/project-history.bundle
git fetch /path/to/01_SOURCE/project-history.bundle 'refs/*:refs/remotes/bundle/*'
```

---

## 9. Security notes

- Never commit or print `.env`, DB passwords, `APP_KEY` or SMTP secrets.
- Keep `.env` and `04_SECURE_ENV/.env` at mode `600`.
- Do not use `chmod 777`.
- Do not run Apache/PHP as root.
- Do not disable CSRF.
- The original Windows backup is read-only; never overwrite it.
- The dev router blocks `.env`, `.git`, `app/`, `tools/`, `tests/`, `vendor/`,
  `storage/`, `tmp/`, `PAOS.pdf` and archive/SQL files.

---

## 10. Troubleshooting

| Symptom | Cause | Fix |
|---------|-------|-----|
| `1045 Access denied` | app DB user missing | create user with `.env` password |
| `419 Your form expired` | session store unwritable | set private `session.save_path` (mode 700) |
| Uploads fail | `UPLOAD_DIR` missing/unwritable | create dir owned by web user, mode 700 |
| `Unknown column 'is_deleted'` on fresh install | stale `current_schema.sql` | restore from SQL dump, or apply migrations 018–022 |
| `Unknown column 'curriculum_subject_id'` | migrations 020–022 not applied | apply after approval + backup |
| MariaDB won't start | stale `mysql.sock` / permissions | `sudo /opt/lampp/lampp restart` |

---

## 11. Related reports

- `FULL_SYSTEM_RESTORATION_AUDIT.md`
- `DATABASE_RESTORATION_VERIFICATION.md`
- `WINDOWS_TO_LINUX_MIGRATION_REPORT.md`
- `SYSTEM_FUNCTIONAL_TEST_REPORT.md`
- `FINAL_BACKUP_MANIFEST.md`
