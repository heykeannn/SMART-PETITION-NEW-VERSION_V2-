# Final Backup Manifest

**Backup name:** `EVSU_LINUX_BACKUP_20261129`
**Created:** 2026-11-29 (PST)
**Platform:** Linux Mint + XAMPP (MariaDB 10.11.19, PHP 8.3.37)
**Git branch:** `backup-before-format-20261128`
**Staging path:** `/home/kean/.local/share/evsu/final_backup/EVSU_LINUX_BACKUP_20261129`
**Target path:** `/media/kean/HDD/EVSU_LINUX_BACKUP_20261129` (external HDD)

---

## 1. Components

| # | Component | Path | Files | Size |
|---|-----------|------|-------|------|
| 1 | Source code | `01_SOURCE/SMART-PETITION-BACKUP/` | 322 | ~6.9 MB |
| 2 | Git history bundle | `01_SOURCE/project-history.bundle` | 1 | ~3.0 MB |
| 3 | Database export | `02_DATABASE_EXPORT/` | 2 | 130,462 B |
| 4 | External uploads | `03_EXTERNAL_UPLOADS/` | 8 + manifest | ~1.8 MB |
| 5 | Secure env | `04_SECURE_ENV/` | 5 | ~72 KB |
| 6 | Runtime config | `05_RUNTIME_CONFIG/` | 4 | ~12 KB |
| 7 | Linux scripts | `06_LINUX_SCRIPTS/` | 3 | ~8 KB |
| 8 | Reports | `07_REPORTS/` | 6 | ~60 KB |
| 9 | Restore guide | `08_RESTORATION_GUIDE/` | 1 | ~12 KB |
| 10 | README + manifest + checksums | root | 3 | ~20 KB |

---

## 2. Key artifact hashes (SHA-256)

| Artifact | SHA-256 |
|----------|---------|
| Database dump `evsu_petition_system_current_20261129_040612.sql` | `f8f6ff98219a6fe3c6c1d83552e932710c1f41dc58bb3080722e03891e24f0bf` |
| Git bundle `project-history.bundle` | `14738bee0c71aee2127e07305e6fa426e0d4176568dd66809b2a814a40d0b5f6` |
| Uploads `SHA256SUMS.txt` | `311d56ce42a04bbb983565bcb3b64fd9eb6ea9b9e5407a0553c3d678e9f973ff` |
| Secure `.env` | `546d4399c2095a3ab0f04bbe5db889165537b6484dbf3c7e739e6da3ffafa36e` |
| Full manifest `SHA256SUMS.txt` | *(see file; self-hash not embedded)* |

> The `.env` hash is provided for integrity checking only. It does not reveal
> any secret. Verify with:
> `sha256sum -c 04_SECURE_ENV/.env.sha256`

---

## 3. Database export facts

| Property | Value |
|----------|-------|
| Server | MariaDB 10.11.19 |
| Database | `evsu_petition_system` |
| Tables | 38 |
| Rows | 1,065 |
| Schema version | 19 |
| Foreign keys | 62 |
| CHECK constraints | 23 |
| Charset / collation | `utf8mb4` / `utf8mb4_unicode_ci` |
| Views / triggers / routines | 0 / 0 / 0 |

Restore-verified: imported into an isolated database with **0 structural
differences** and identical row counts. See
`DATABASE_RESTORATION_VERIFICATION.md`.

---

## 4. Upload inventory

| File | Bytes | SHA-256 (prefix) |
|------|-------|------------------|
| `d44877…png` | 281,069 | `e272d297b5ed8680…` |
| `15071e…pdf` | 51 | `11c312143600449e…` *(demo placeholder row)* |
| `a42f2f…png` | 271,962 | `625e0f1cb69a9dab…` |
| `03957f…png` | 288,022 | `b5d196beaf1a78e5…` |
| `c5bfa1…png` | 275,537 | `f991cdf9cfae2639…` |
| `33c771…png` | 275,537 | `f991cdf9cfae2639…` |
| `4eb013…png` | 271,962 | `625e0f1cb69a9dab…` |
| `paos/c5e23b…pdf` | 139,803 | `005c365c4d03433f…` |

7 of 8 files match the database exactly. `15071e…pdf` is a pre-existing demo
record with a placeholder hash/size; it does not affect functionality.

---

## 5. Reports included

1. `FULL_SYSTEM_RESTORATION_AUDIT.md`
2. `DATABASE_RESTORATION_VERIFICATION.md`
3. `WINDOWS_TO_LINUX_MIGRATION_REPORT.md`
4. `SYSTEM_FUNCTIONAL_TEST_REPORT.md`
5. `LINUX_BACKUP_AND_RESTORATION_GUIDE.md`
6. `FINAL_BACKUP_MANIFEST.md` (this file)

---

## 6. Verification status

| Check | Status |
|-------|--------|
| All backup files hashed | PASS |
| `sha256sum -c SHA256SUMS.txt` | PASS (run on assembly) |
| DB dump isolated restore | PASS (38 tables, 1,065 rows, 0 diffs) |
| Source PHP lint | PASS (0 errors / 140 files) |
| Uploads referenced vs present | PASS (8/8 present, 0 missing) |
| Secrets excluded from `01_SOURCE` | PASS (`.env`, `.runtime`, `.git` excluded) |
| Secure files mode 600 / dirs 700 | PASS |

---

## 7. How to verify

```bash
cd EVSU_LINUX_BACKUP_20261129
sha256sum -c SHA256SUMS.txt
./06_LINUX_SCRIPTS/verify-backup.sh
```

---

## 8. Encryption

The backup must be encrypted before leaving the machine:

```bash
./06_LINUX_SCRIPTS/encrypt-backup.sh
```

This produces `EVSU_LINUX_BACKUP_20261129.tar.gz.gpg` (AES-256, SHA-512 S2K)
with a passphrase entered only in your terminal, plus a `.sha256` checksum. The
plaintext archive is shredded afterward.

---

## 9. Handling notes

- `04_SECURE_ENV/` contains `APP_KEY`, DB and SMTP credentials. Keep private.
- Original Windows backup at `/media/kean/HDD/EVSU_SYSTEM_BACKUP` is read-only
  and must never be modified or overwritten.
- Do not drop/truncate/replace the active database without explicit approval.
