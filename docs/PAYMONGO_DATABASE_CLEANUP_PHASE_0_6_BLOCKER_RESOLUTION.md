# PayMongo Database Cleanup Phase 0.6 — Blocker Resolution

**Date:** 2026-12-09 (Asia/Manila)  
**Database:** `evsu_petition_system`  
**Verdict:** **BLOCKED**  
**Scope:** Documentation, verified private manifests, file metadata/hash checks, and minimal read-only database checks. No backup, data copy, scratch database, rehearsal, file permission change, or institutional deletion was performed.

## 1. Sources and manifest integrity

The brief names `CONTROLLED_INSTITUTIONAL_DATABASE_CLEAN_RESET_PREPARATION_REPORT.md`; that filename is absent. The applicable report is [Controlled Database Clean Reset Preparation](./CONTROLLED_DATABASE_CLEAN_RESET_PREPARATION_REPORT.md). I also reviewed the [deletion pre-audit](./INSTITUTIONAL_DATABASE_CLEAN_RESET_PREAUDIT.md), [Phase 0 database audit](./PAYMONGO_PHASE_0_DATABASE_ENVIRONMENT_READINESS_AUDIT.md), [database restoration verification](./DATABASE_RESTORATION_VERIFICATION.md), and [final backup manifest](./FINAL_BACKUP_MANIFEST.md). Historical backup and restoration results do not certify the current 64-table database.

Both existing private manifests match the SHA-256 values recorded in the preparation report, and the exact-ID manifest's embedded hashes match its private source snapshot, FK metadata, and file manifest. The source snapshot is dated 2026-12-09 00:24:07 Asia/Manila. The manifests were **read and preserved unchanged**.

| Restricted artifact | SHA-256 verification |
|---|---|
| [Exact-ID rehearsal manifest](/home/kean/.local/share/evsu/cleanup_prep_20261209/evsu_cleanup_rehearsal_manifest.json) | `26e34c3ffd2f27ef14fc77f6cfcaa9663b47e0d19b99d7eec2f321f97294202c` — **PASS** |
| [File quarantine manifest](/home/kean/.local/share/evsu/cleanup_prep_20261209/evsu_cleanup_prep_file_manifest.json) | `366b0e046feb5cd48ae902c834127c2d6761c47330f7961ac42515b121695a00` — **PASS** |

The exact file keys and primary keys stay in the restricted manifests; they are omitted here. The private directory remains mode 0700 and its manifest files mode 0600.

## 2. Authorization and backup readiness

**Institutional backup authorization: NOT DOCUMENTED.** The reviewed reports say authorization was pending. The current brief expressly says that the user's confirmation of capstone-test provenance is not institutional authorization for backup or data handling. No documented institutional data-owner approval, approved backup destination and retention policy, authorized operator, or authorized scratch target was provided. Accordingly, the backup gate is **BLOCKED**. No institutional backup was created, no data was copied, and no scratch database was created.

The known November 29 verified backup contains an older 38-table, 1,065-row state; the visible December 7 migration backups predate the current snapshot. Neither is a verified complete pre-cleanup recovery point for the present 64-table state. **Current full backup: NOT VERIFIED. Restore: NOT ATTEMPTED.**

Before an operator proceeds, the institution must document approval naming: the source database; the permitted full database and external-file export; handling of accounts, payment/receipt records, and uploaded evidence; the responsible data owner and operator; destination, encryption, access, retention, and destruction rules; an exact scratch database name and isolated storage; a scratch-only credential with no institutional database privileges; the rehearsal window; and who will review results. This authorization must also resolve the 51-byte document's disposition and the PAOS read-access method. Separate final approval is still required for any institutional deletion.

**Safe sequence after authorization:** verify `SELECT DATABASE()` equals `evsu_petition_system`; export a full consistent dump including schema, rows, triggers, routines/events if present, and `schema_versions` into restricted storage outside the web root; back up and hash all referenced external files; verify exit status, dump completeness, per-file checksums, and the current source counts/fingerprints. Before any restore, inspect the entire dump, including routine/event/trigger bodies, for `USE`, `CREATE DATABASE`, `DROP DATABASE`, and schema-qualified operations; reject any statement that can select or alter the institutional schema. Do not try to make an unsafe dump safe by deleting a few text lines. Provision and verify the exact authorized scratch identity and scratch-only grants, then restore and compare schema, rows, accounts, hashes, FKs, triggers, and migration markers before rehearsal. No step in this sequence was executed here.

## 3. PAOS PDF access blocker

All 12 inaccessible PDFs still exist at exact paths of the form `/home/kean/.local/share/evsu/uploads/paos/<file_key>`. Their 12 exact `file_key` values and stored expected hashes are in the verified restricted file manifest. Each file is owned by UID/GID **65534:65534** (`nobody:nogroup`) with mode **0600**. The current audit process runs as UID 1000 (`kean`) and cannot read their bytes. The parent path is owned by `kean`; `/home/kean` is mode 0750, the EVSU private root 0710, and the upload/PAOS directories 0730. The UID 65534 file owner does not by itself establish usable path access through those parent directories. The files are **unverified, not shown to be corrupt**.

The application has a read-only hash verifier, `paos_version_file()`, and a privileged operator could calculate SHA-256 without changing file contents. **No approved operator or read-only access route for these 12 files is documented or demonstrated in this audit.** An institution-authorized system/storage administrator must identify the intended service account and access policy, then verify every PDF through a specifically approved read-only method. The operator should record each actual SHA-256 and byte count against the database and private manifest, including any mismatch. Do not use `chmod`, `chown`, a move/copy, or a database-hash edit to bypass the gate.

## 4. Petition document mismatch and owner disposition

The single mismatched petition document is labeled **PETITION-FILE-REVIEW-01** here. It is linked to one petition in the 123-row candidate set; its exact row, petition, and storage keys remain in the restricted manifests. A fresh read-only file hash and minimal database SELECT confirm:

| Field | Finding |
|---|---|
| Stored database `sha256` value | `sample-sha256-hash` — a literal placeholder, **not a valid 64-character SHA-256 digest** |
| Observed file SHA-256 | `11c312143600449e805ff53a22f484cead0a72dc5b874955fd79d50f322e0ef4` |
| Stored versus observed size | 2,048 bytes versus **51 bytes** |
| Observed file metadata | `application/pdf`; UID/GID 1000:1000; mode 0600; modified 2026-11-10 01:20:50 Asia/Manila |
| Location | Private upload root `/home/kean/.local/share/evsu/uploads/`; exact opaque filename in the restricted file manifest |
| Historical evidence | The November 29 [restoration verification](./DATABASE_RESTORATION_VERIFICATION.md) already recorded this same placeholder hash and 51-byte size, so the mismatch predates Phase 0.6. |

**Hypotheses, not findings:** the file and row may have been created as a deliberately tiny capstone fixture, or the row's size/hash may have remained as placeholder metadata after a test file was supplied. The historical report supports a pre-existing test fixture but does not itself authorize deletion or a metadata correction. There is no evidence here of a new file change or of malicious alteration.

**Owner decision required:** the institutional data/records owner must state in writing whether to retain and back up this fixture as an explicitly documented integrity exception, provide a verified original for a separately approved correction, or take another approved records action. The current file and database value must remain unchanged until that decision. This exception must be covered in the backup and scratch-restore acceptance criteria.

## 5. Cleanup scope and FK guard

The existing manifest remains exactly **123 scratch rehearsal candidate rows** across 17 business/mixed tables. Eight `enrollment_*` notifications remain outside the candidate set; seven petition-linked notifications are candidates. All **47 protected tables**, including academic proofs and audit/security records, remain outside deletion scope. The live minimal read-only check returned **20 users, five students, 15 employees, five faculty profiles, and two academic proofs**. It found **64 tables and 136 FK constraints**, with `foreign_key_checks=1` at both session and global scope. The freshly read FK/trigger metadata is byte-identical to the verified private FK map; every business-to-business FK edge respects the manifest's child-first order. No table or row was added to the candidate set.

This verifies the *current manifest structure and narrow live guards*, not a completed restore or a fresh full data inventory. Recheck the exact IDs, rows, FK orphans, and all protected fingerprints against a new source snapshot immediately before any authorized scratch rehearsal. Preserve accounts, the eight enrollment notices, shared academic proofs, reference/configuration data, migration markers, and audit history.

## 6. Remaining gates and exact next steps

| Gate | Status | Required authorized action |
|---|---|---|
| Institutional backup/data-handling authorization | **BLOCKED** | Obtain the written scope and operator approval described in §2. |
| Complete current database backup | **BLOCKED** | Authorized operator creates and verifies a full dump and safe restore format. |
| All 24 transaction-file candidates backed up or dispositioned | **BLOCKED** | Verify the 12 PAOS PDFs through approved read-only access; resolve PETITION-FILE-REVIEW-01; verify and protect all 24 file candidates. |
| Isolated scratch database and grants | **BLOCKED** | Approve exact scratch identity and prove its credential has no institutional privileges. |
| Verified scratch restore | **BLOCKED** | Restore only after dump screening; reconcile source counts, 20 accounts, 47 protected fingerprints, 136 FKs, six triggers, migration history, and file hashes. |
| Transactional scratch-only cleanup rehearsal | **NOT RUN** | After every preceding gate passes, use the unchanged exact-ID manifest in child-first order with FK enforcement on; abort on any unexpected row, payment/notice ambiguity, protected change, or failed validation. |

After a verified restore, the operator should refresh the source snapshot and manifest if institutional rows have changed, obtain review of any difference, then rehearse the 123 candidate removals **only in scratch**. Confirm all accounts, eight enrollment notices, academic proofs, other protected tables and hashes, schema, FKs, subject availability, and prerequisite behavior remain intact. Record test evidence and a rollback result. No institutional deletion follows from a successful scratch test without separate final authorization.

**Final verdict: BLOCKED.** The authorization, current verified backup, file-integrity disposition, scratch identity, and restore gates remain open. **No institutional database change or deletion was made in Phase 0.6.**
